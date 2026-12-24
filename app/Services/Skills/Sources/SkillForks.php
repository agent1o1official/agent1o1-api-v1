<?php

declare(strict_types=1);

namespace App\Services\Skills\Sources;

use App\Enums\Skills\SkillSourceStatus;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Skills\SkillSource;
use App\Services\Integrations\Credentials\ConnectedAccounts;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Skills\Packages\SkillPackageParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Move a one-way source onto the member's own fork so its skills can be edited and published, and bring the original's updates in later.
 */
final readonly class SkillForks
{
    public function __construct(
        private ConnectedAccounts $accounts,
        private GitHubSkillRepository $repository,
        private TwoWaySkillSync $twoWay,
        private SkillPackageParser $parser,
    ) {}

    /**
     * Start using a fork: create one, or use an existing fork; the switch happens once GitHub has it ready.
     *
     * @throws ValidationException
     */
    public function begin(SkillSource $source, User $user, string $credentialId, ?string $existingFork): void
    {
        if ($source->two_way || $source->fork_request !== null || $source->last_commit_sha === null) {
            throw ValidationException::withMessages(['repo' => 'Finish importing this repository before creating a fork. Two-way sources already have a publishing destination.']);
        }

        $credential = $this->accounts->pick($source->workspace, $user, 'github', $credentialId);
        $original = clone $source;
        $original->setRelation('credential', $credential);
        $branch = $this->repository->branch($original);

        $source->forceFill([
            'fork_request' => ['repo' => $existingFork ?? $this->repository->createFork($original), 'branch' => $branch, 'credential_id' => $credential->id],
            'status' => SkillSourceStatus::Forking,
            'last_error' => null,
        ])->save();
    }

    /** Switch the source to its fork once the fork is ready; false while GitHub is still making it. */
    public function complete(SkillSource $source): bool
    {
        $request = $source->fork_request;

        if ($request === null) {
            return true;
        }

        $credential = ConnectorCredential::query()->where('workspace_id', $source->workspace_id)->with('connector')->find($request['credential_id']);

        if ($credential === null || ($credential->isExpired() && ! $credential->canRefresh())) {
            throw new RuntimeException('Reconnect the GitHub account used to create the fork, or cancel this fork connection.');
        }

        $fork = clone $source;
        $fork->forceFill(['repo' => $request['repo'], 'branch' => $request['branch'], 'two_way' => true])->setRelation('credential', $credential);

        if (! $this->repository->forkReady($fork)) {
            $source->forceFill(['status' => SkillSourceStatus::Forking, 'last_error' => null])->save();

            return false;
        }

        $access = $this->repository->requireWriteAccess($fork);

        if (strcasecmp((string) $access['parent_repo'], $source->repo) !== 0) {
            throw new RuntimeException('Choose a direct fork of '.$source->repo.'. The original connection is unchanged.');
        }

        $taken = SkillSource::query()->where('workspace_id', $source->workspace_id)->whereKeyNot($source->id)->get(['repo', 'path'])
            ->contains(fn (SkillSource $other): bool => strcasecmp($other->repo, $fork->repo) === 0 && $other->path === $source->path);

        if ($taken) {
            throw new RuntimeException('This fork folder is already connected to this workspace.');
        }

        $this->parser->parse($this->repository->files($fork, $this->repository->headCommit($fork, (string) $fork->branch)), $source->path, strict: true);

        DB::transaction(function () use ($source, $fork, $access, $credential): void {
            foreach ($source->skills as $skill) {
                if ($skill->origin_url === null) {
                    $skill->forceFill(['origin_url' => $source->url($skill->source_path)])->save();
                }
            }

            $source->forceFill([
                'upstream_repo' => $source->repo,
                'upstream_branch' => $fork->branch,
                'repo' => $fork->repo,
                'branch' => $fork->branch,
                'two_way' => true,
                'connector_credential_id' => $credential->id,
                'repository_private' => $access['private'],
                'sync_baseline' => $this->twoWay->snapshot($source),
                'sync_conflicts' => null,
                'fork_request' => null,
                'last_commit_sha' => null,
                'status' => SkillSourceStatus::Ready,
                'last_error' => null,
            ])->save();
        });

        $source->unsetRelation('credential');

        return true;
    }

    /** Keep the original repository and drop the pending fork. */
    public function cancel(SkillSource $source): void
    {
        if ($source->fork_request !== null) {
            $source->forceFill(['fork_request' => null, 'status' => SkillSourceStatus::Ready, 'last_error' => null])->save();
        }
    }

    /**
     * Show what the original repository changed since the fork last took its updates.
     *
     * @return array{repo: string, fork_sha: string, upstream_sha: string, commits_ahead: int, files: list<array{path: string, status: string, patch: ?string}>, files_truncated: bool}
     */
    public function upstream(SkillSource $source): array
    {
        if ($source->upstream_repo === null || $source->upstream_branch === null) {
            throw new RuntimeException('This source has no original repository to check.');
        }

        $original = clone $source;
        $original->forceFill(['repo' => $source->upstream_repo, 'branch' => $source->upstream_branch]);

        $forkSha = $this->repository->headCommit($source, (string) $source->branch);
        $upstreamSha = $this->repository->headCommit($original, (string) $original->branch);
        $comparison = $this->repository->compare($source, $forkSha, $upstreamSha);
        $files = Cast::rows($comparison['files'] ?? []);

        return [
            'repo' => (string) $source->upstream_repo,
            'fork_sha' => $forkSha,
            'upstream_sha' => $upstreamSha,
            'commits_ahead' => Cast::int($comparison['ahead_by'] ?? 0),
            'files' => array_map(fn (array $file): array => ['path' => Cast::string($file['filename'] ?? ''), 'status' => Cast::string($file['status'] ?? ''), 'patch' => is_string($file['patch'] ?? null) ? $file['patch'] : null], $files),
            'files_truncated' => count($files) >= 300,
        ];
    }

    /**
     * Merge the reviewed original updates into the fork; they are imported on the next sync.
     *
     * @throws ValidationException
     */
    public function applyUpstream(SkillSource $source, string $forkSha, string $upstreamSha): void
    {
        if ($this->twoWay->pendingPaths($source) !== [] || filled($source->sync_conflicts)) {
            throw ValidationException::withMessages(['fork_sha' => 'Sync local edits and resolve conflicts before updating from the original repository.']);
        }

        $access = $this->repository->requireWriteAccess($source);

        if ($source->upstream_repo === null || strcasecmp((string) $access['parent_repo'], $source->upstream_repo) !== 0) {
            throw new RuntimeException('This repository is no longer a fork of the recorded original.');
        }

        $preview = $this->upstream($source);

        if ($preview['fork_sha'] !== $forkSha || $preview['upstream_sha'] !== $upstreamSha) {
            throw ValidationException::withMessages(['upstream_sha' => 'The repositories changed after this review. Check for updates again.']);
        }

        if ($preview['commits_ahead'] > 0) {
            $this->repository->merge($source, $upstreamSha);
        }
    }
}
