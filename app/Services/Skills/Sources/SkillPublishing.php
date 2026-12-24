<?php

declare(strict_types=1);

namespace App\Services\Skills\Sources;

use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Skills\Packages\SkillPackageWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Copy a synced skill into an editable one, and publish a workspace skill to a GitHub repository. */
final readonly class SkillPublishing
{
    public function __construct(
        private SkillSources $sources,
        private GitHubSkillRepository $repository,
        private SkillPackageWriter $writer,
    ) {}

    /** Make an editable copy of a skill, remembering where the original came from. */
    public function copy(Skill $original, User $user): Skill
    {
        return DB::transaction(function () use ($original, $user): Skill {
            $copy = $original->replicate(['skill_source_id', 'source_path', 'source_name', 'version']);
            $copy->fill(['name' => Skill::uniqueName($original->workspace_id, Str::limit($original->name, 248, '').' (copy)'), 'slug' => Str::limit(Str::slug($original->name), 248, '').'-'.Str::lower(Str::random(6)), 'created_by' => $user->id]);
            $copy->forceFill(['origin_url' => $original->origin_url ?? $original->source?->url($original->source_path), 'version' => 1])->save();

            foreach ($original->references as $reference) {
                $copy->references()->create($reference->only(['title', 'content', 'sort_order']));
            }

            foreach ($original->scripts as $script) {
                $copy->scripts()->create($script->only(['name', 'description', 'language', 'code', 'is_enabled']));
            }

            return $copy;
        });
    }

    /**
     * Check what an account may do with a repository.
     *
     * @param  array<string, mixed>  $data
     *
     * @return array{repo: string, branch: string, private: bool, can_push: bool, reason: ?string, parent_repo: ?string}
     *
     * @throws ValidationException
     */
    public function access(Workspace $workspace, User $user, array $data): array
    {
        return $this->repository->access($this->sources->unsaved($workspace, $user, $data));
    }

    /**
     * Publish a skill to a new folder of a repository; it stays synced two ways, or disconnects after this publish.
     *
     * @param  array{repo: string, branch: string, credential_id: string, path: string, keep_synced: bool}  $data
     *
     * @throws ValidationException
     */
    public function publish(Workspace $workspace, User $user, Skill $skill, array $data): SkillSource
    {
        if ($skill->isSynced()) {
            throw ValidationException::withMessages(['skill_id' => 'Make an editable copy before publishing an imported skill.']);
        }

        $path = $this->sources->validPath($data['path'], 'path');
        $candidate = $this->sources->unsaved($workspace, $user, $data);
        $access = $this->repository->requireWriteAccess($candidate);
        $candidate->forceFill(['branch' => $access['branch'], 'two_way' => true]);
        $files = $this->repository->files($candidate, $this->repository->headCommit($candidate, $access['branch']));

        foreach (array_keys($files) as $existing) {
            $folder = dirname($existing);

            if ($existing === $path.'/SKILL.md' || (basename($existing) === 'SKILL.md' && $folder !== $path && ($folder === '.' || str_starts_with($path.'/', $folder.'/') || str_starts_with($folder.'/', $path.'/')))) {
                throw ValidationException::withMessages(['path' => 'This folder overlaps an existing skill. Choose a new folder.']);
            }
        }

        if ($this->sources->ofWorkspace($workspace)->count() >= SkillSources::MAX_PER_WORKSPACE) {
            throw ValidationException::withMessages(['repo' => 'This workspace has reached its repository limit.']);
        }

        $defaultBranch = null;

        foreach ($this->sources->ofWorkspace($workspace)->get() as $existing) {
            $existingPath = Cast::string($existing->path);

            if (strcasecmp($existing->repo, $candidate->repo) !== 0 || ! ($existingPath === '' || $existingPath === $path || str_starts_with($path.'/', $existingPath.'/') || str_starts_with($existingPath.'/', $path.'/'))) {
                continue;
            }

            // A source without a branch follows the repository's default one.
            $existingBranch = $existing->branch ?? ($defaultBranch ??= $this->repository->branch((clone $candidate)->forceFill(['branch' => null])));

            if ($existingBranch === $candidate->branch) {
                throw ValidationException::withMessages(['path' => 'This folder overlaps a connected repository source. Choose a different folder or branch.']);
            }
        }

        return DB::transaction(function () use ($workspace, $candidate, $skill, $data, $path, $access): SkillSource {
            $locked = Skill::query()->where('workspace_id', $workspace->id)->lockForUpdate()->findOrFail($skill->id);

            if ($locked->isSynced()) {
                throw ValidationException::withMessages(['skill_id' => 'This skill is already connected to a repository.']);
            }

            $candidate->forceFill([
                'path' => $path,
                'two_way' => true,
                'publish_once' => ! $data['keep_synced'],
                'repository_private' => $access['private'],
                'sync_baseline' => [],
                'is_shared' => $locked->is_shared,
                'upstream_repo' => $access['parent_repo'],
                'upstream_branch' => $access['parent_repo'] !== null ? $access['branch'] : null,
            ])->save();

            $locked->forceFill(['skill_source_id' => $candidate->id, 'source_path' => $path]);

            try {
                $this->writer->files($this->writer->fromSkill($locked));
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['path' => $e->getMessage()]);
            }

            $locked->save();

            return $candidate;
        });
    }
}
