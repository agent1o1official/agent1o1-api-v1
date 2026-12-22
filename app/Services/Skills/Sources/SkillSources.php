<?php

declare(strict_types=1);

namespace App\Services\Skills\Sources;

use App\Data\Skills\SkillPackage;
use App\Enums\Skills\SkillSourceStatus;
use App\Jobs\Skills\SyncSkillSourceJob;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Credentials\ConnectedAccounts;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Skills\Packages\SkillPackageParser;
use App\Services\Skills\Packages\SkillPackageWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Connect, preview, configure and disconnect the GitHub repositories a workspace syncs skills from. */
final readonly class SkillSources
{
    public const int MAX_PER_WORKSPACE = 20;

    public function __construct(
        private ConnectedAccounts $accounts,
        private GitHubSkillRepository $repository,
        private SkillPackageParser $parser,
        private SkillPackageWriter $writer,
        private TwoWaySkillSync $twoWay,
    ) {}

    /**
     * List the skills a repository folder holds, without connecting it.
     *
     * @param  array<string, mixed>  $data
     *
     * @return array{repo: string, branch: string, path: ?string, commit_sha: string, skills: list<array{path: string, name: string, description: ?string}>}
     *
     * @throws ValidationException
     */
    public function preview(Workspace $workspace, User $user, array $data): array
    {
        $source = $this->unsaved($workspace, $user, $data);
        $branch = $this->repository->branch($source);
        $sha = $this->repository->headCommit($source, $branch);
        $packages = $this->parser->parse($this->repository->files($source, $sha), $source->path);

        return [
            'repo' => $source->repo,
            'branch' => $branch,
            'path' => $source->path,
            'commit_sha' => $sha,
            'skills' => array_map(fn (SkillPackage $package): array => ['path' => $package->path, 'name' => $package->name, 'description' => $package->description], $packages),
        ];
    }

    /**
     * Connect a repository folder and start its first sync.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(Workspace $workspace, User $user, array $data): SkillSource
    {
        $source = $this->unsaved($workspace, $user, $data);

        if ($this->ofWorkspace($workspace)->count() >= self::MAX_PER_WORKSPACE) {
            throw ValidationException::withMessages(['repo' => 'This workspace has reached its limit of skill repositories.']);
        }

        if ($this->ofWorkspace($workspace)->get(['repo', 'path'])->contains(fn (SkillSource $other): bool => strcasecmp($other->repo, $source->repo) === 0 && $other->path === $source->path)) {
            throw ValidationException::withMessages(['repo' => 'Skills are already synced from this repository folder.']);
        }

        $twoWay = (bool) (Validator::make($data, ['two_way' => ['sometimes', 'boolean']])->validate()['two_way'] ?? false);

        if ($twoWay) {
            if ($source->credential === null) {
                throw ValidationException::withMessages(['credential_id' => 'Connect a GitHub account with repository write access to enable two-way sync.']);
            }

            $this->applyAccess($source, $this->requireWritable($source));
        }

        $source->forceFill(['is_shared' => (bool) ($data['is_shared'] ?? true), 'two_way' => $twoWay])->save();
        $this->queueSync($source, force: true);

        return $source;
    }

    /**
     * Change the account, branch or two-way setting; switching two-way off or the branch needs nothing pending.
     *
     * @param  array{two_way: bool, branch?: ?string, credential_id?: ?string}  $data
     *
     * @throws ValidationException
     */
    public function configure(SkillSource $source, User $user, array $data): void
    {
        $credentialId = $data['credential_id'] ?? null;

        // Turning publishing on writes with the account, so the member must be able to use it themselves.
        if (blank($credentialId) && $data['two_way'] && ! $source->two_way) {
            $credentialId = $source->connector_credential_id;
        }

        $credential = filled($credentialId) ? $this->accounts->pick($source->workspace, $user, 'github', $credentialId) : $source->credential;

        if ($data['two_way'] && $credential === null) {
            throw ValidationException::withMessages(['credential_id' => 'Connect a GitHub account with repository write access to enable two-way sync.']);
        }

        if ($source->fork_request !== null) {
            throw ValidationException::withMessages(['two_way' => 'Finish or cancel the pending fork connection first.']);
        }

        $branch = $data['branch'] ?? null;

        if (filled($branch) && $branch !== $source->branch) {
            if ($source->two_way && ($this->twoWay->pendingPaths($source) !== [] || filled($source->sync_conflicts))) {
                throw ValidationException::withMessages(['branch' => 'Sync pending edits before choosing a different branch.']);
            }

            $source->forceFill(['branch' => $branch, 'last_commit_sha' => null]);
        }

        if ($data['two_way']) {
            $candidate = clone $source;
            $candidate->setRelation('credential', $credential);
            $this->applyAccess($source, $this->requireWritable($candidate));
        }

        $snapshot = $this->twoWay->snapshot($source);

        if ($source->two_way && ! $data['two_way'] && ($snapshot != ($source->sync_baseline ?? []) || filled($source->sync_conflicts))) {
            throw ValidationException::withMessages(['two_way' => 'Sync or resolve pending changes before disabling two-way sync.']);
        }

        $source->forceFill(['two_way' => $data['two_way'], 'connector_credential_id' => $credential?->id, 'sync_baseline' => $source->two_way ? $source->sync_baseline : $snapshot])->save();
        $source->unsetRelation('credential');
    }

    /**
     * Link an unsynced skill to a folder of a two-way source; the next sync writes it to GitHub.
     *
     * @throws ValidationException
     */
    public function export(SkillSource $source, Skill $skill, string $path): void
    {
        if (! $source->two_way || $skill->isSynced()) {
            throw ValidationException::withMessages(['skill_id' => 'Choose an unsynced skill and a repository with two-way sync enabled.']);
        }

        $this->requireWritable($source);
        $path = $this->validPath(trim($path, '/'), 'path');
        $path = ltrim(($source->path !== null ? $source->path.'/' : '').$path, '/');

        foreach ($source->skills()->withTrashed()->pluck('source_path') as $existing) {
            $existing = Cast::string($existing);

            if ($existing === '' || $existing === $path || str_starts_with($path, $existing.'/') || str_starts_with($existing, $path.'/')) {
                throw ValidationException::withMessages(['path' => 'Choose a folder that does not overlap another synced skill.']);
            }
        }

        if ($source->skills()->count() >= SkillPackageParser::MAX_SKILLS) {
            throw ValidationException::withMessages(['skill_id' => 'This source already has 100 skills.']);
        }

        $skill->forceFill(['skill_source_id' => $source->id, 'source_path' => $path, 'source_name' => null]);

        try {
            $this->writer->files($this->writer->fromSkill($skill));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['skill_id' => $e->getMessage()]);
        }

        $skill->save();
    }

    /**
     * Record how to settle a conflict: keep the workspace's version, GitHub's, or a combined one.
     *
     * @param  ?array<string, string>  $files  the combined skill's files, relative to its folder
     *
     * @throws ValidationException
     */
    public function resolve(SkillSource $source, string $path, string $resolution, string $commit, ?array $files = null): void
    {
        $conflicts = $source->sync_conflicts ?? [];
        $found = false;

        foreach ($conflicts as $index => $conflict) {
            if (($conflict['path'] ?? null) !== $path || ($conflict['commit_sha'] ?? null) !== $commit) {
                continue;
            }

            if ($resolution === 'merged') {
                $conflict['merged'] = $this->combined($path, $files);
            }

            $conflict['resolution'] = $resolution;
            $conflicts[$index] = $conflict;
            $found = true;
        }

        if (! $found) {
            throw ValidationException::withMessages(['path' => 'This conflict has changed. Reload the source and choose again.']);
        }

        $source->forceFill(['sync_conflicts' => $conflicts])->save();
    }

    /** Mark a source pending and queue its sync. */
    public function queueSync(SkillSource $source, bool $force = false): void
    {
        $source->forceFill(['status' => SkillSourceStatus::Pending])->save();

        dispatch(new SyncSkillSourceJob($source->id, $force));
    }

    /** Disconnect a source, keeping its skills as ordinary ones that remember where they came from, or removing them. */
    public function disconnect(SkillSource $source, bool $keepSkills): void
    {
        DB::transaction(function () use ($source, $keepSkills): void {
            if ($keepSkills) {
                foreach ($source->skills()->withTrashed()->get() as $skill) {
                    $skill->forceFill(['origin_url' => $skill->origin_url ?? $source->url($skill->source_path), 'skill_source_id' => null, 'source_path' => null, 'source_name' => null])->save();
                }
            } else {
                $source->skills()->delete();
            }

            $source->delete();
        });
    }

    /**
     * Build a source from what the member entered, without saving it; a pasted GitHub link is understood.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function unsaved(Workspace $workspace, User $user, array $data): SkillSource
    {
        $location = $this->location(Cast::string($data['repo'] ?? ''));

        $validated = Validator::make([
            ...$data,
            'repo' => $location['repo'],
            'branch' => filled($data['branch'] ?? null) ? $data['branch'] : $location['branch'],
            'path' => filled($data['path'] ?? null) ? $data['path'] : $location['path'],
        ], [
            'repo' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', 'not_regex:/(^|\/)\.{1,2}(\/|$)/'],
            'branch' => ['nullable', 'string', 'max:255', 'regex:/^[^\s~^:?*\[\\\\]+$/', 'not_regex:/\.\./'],
            'path' => ['nullable', 'string', 'max:500', 'not_regex:/(^|\/)\.\.(\/|$)/'],
            'credential_id' => ['nullable', 'string'],
        ], ['repo.regex' => 'Enter a GitHub repository as owner/name, or paste its link.', 'repo.not_regex' => 'Enter a GitHub repository as owner/name, or paste its link.'])->validate();

        $credentialId = Cast::string($validated['credential_id'] ?? null);
        $credential = $credentialId !== '' ? $this->accounts->pick($workspace, $user, 'github', $credentialId) : null;
        $branch = trim(Cast::string($validated['branch'] ?? null));
        $path = trim(Cast::string($validated['path'] ?? null), " /\t");

        $source = new SkillSource([
            'workspace_id' => $workspace->id,
            'created_by' => $user->id,
            'connector_credential_id' => $credential?->id,
            'repo' => Cast::string($validated['repo']),
            'branch' => $branch === '' ? null : $branch,
            'path' => $path === '' ? null : $path,
        ]);

        return $source->setRelation('credential', $credential)->setRelation('workspace', $workspace);
    }

    /**
     * Refuse unless the source's account can publish, as a validation error.
     *
     * @return array{repo: string, branch: string, private: bool, can_push: bool, reason: ?string, parent_repo: ?string}
     *
     * @throws ValidationException
     */
    public function requireWritable(SkillSource $source): array
    {
        try {
            return $this->repository->requireWriteAccess($source);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['credential_id' => $e->getMessage()]);
        }
    }

    /**
     * Refuse an unsafe repository path, as a validation error.
     *
     * @throws ValidationException
     */
    public function validPath(string $path, string $field): string
    {
        try {
            $this->writer->validatePath($path);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }

        return $path;
    }

    /**
     * Get the workspace's sources.
     *
     * @return Builder<SkillSource>
     */
    public function ofWorkspace(Workspace $workspace): Builder
    {
        return SkillSource::query()->where('workspace_id', $workspace->id);
    }

    /**
     * Keep the repository's privacy, branch and original repository from its access check.
     *
     * @param  array{repo: string, branch: string, private: bool, can_push: bool, reason: ?string, parent_repo: ?string}  $access
     */
    private function applyAccess(SkillSource $source, array $access): void
    {
        $source->forceFill(['repository_private' => $access['private'], 'branch' => $access['branch'], 'upstream_repo' => $access['parent_repo'], 'upstream_branch' => $access['parent_repo'] !== null ? $access['branch'] : null]);
    }

    /**
     * Check a combined skill and get its files.
     *
     * @param  ?array<string, string>  $files
     *
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    private function combined(string $path, ?array $files): array
    {
        if ($files === null || ! isset($files['SKILL.md'])) {
            throw ValidationException::withMessages(['files' => 'A combined skill must contain SKILL.md.']);
        }

        $repositoryFiles = [];

        foreach ($files as $relative => $content) {
            $repositoryFiles[ltrim($path.'/'.$this->validPath($relative, 'files'), '/')] = $content;
        }

        try {
            $packages = $this->parser->parse($repositoryFiles, strict: true);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['files' => $e->getMessage()]);
        }

        if (count($packages) !== 1 || $packages[0]->path !== $path || array_diff(array_keys($files), array_keys($this->writer->files($packages[0]))) !== []) {
            throw ValidationException::withMessages(['files' => 'Use one complete skill with supported text and script files.']);
        }

        return $this->writer->files($packages[0]);
    }

    /**
     * Read a repository, branch and folder out of what was entered: owner/name, a GitHub link, or a clone address.
     *
     * @return array{repo: string, branch: ?string, path: ?string}
     */
    private function location(string $input): array
    {
        $input = trim($input);
        $pattern = '#^(?:(?:https?://)?(?:www\.)?github\.com/|git@github\.com:)?([^/\s]+)/([^/\s?\#]+?)(?:\.git)?(?:/(?:tree|blob)/([^/\s?\#]+)(?:/([^?\#]*))?)?/?(?:[?\#].*)?$#i';

        if (preg_match($pattern, $input, $match) !== 1) {
            return ['repo' => $input, 'branch' => null, 'path' => null];
        }

        $path = isset($match[4]) ? rawurldecode($match[4]) : null;

        if ($path !== null && preg_match('#(^|/)[^/]+\.[A-Za-z0-9]+$#', $path) === 1) {
            $path = dirname($path) === '.' ? null : dirname($path);
        }

        return ['repo' => "{$match[1]}/{$match[2]}", 'branch' => isset($match[3]) && $match[3] !== '' ? rawurldecode($match[3]) : null, 'path' => $path];
    }
}
