<?php

declare(strict_types=1);

namespace App\Http\Resources\Skills;

use App\Enums\Workspaces\Permission;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\TwoWaySkillSync;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a skill repository, its sync state, and the skills edited here since the last sync.
 *
 * @mixin SkillSource
 */
final class SkillSourceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pending_changes' => $this->resource instanceof SkillSource ? resolve(TwoWaySkillSync::class)->pendingPaths($this->resource) : [],
            'repository_private' => $this->repository_private,
            'upstream_repo' => $this->upstream_repo,
            'upstream_branch' => $this->upstream_branch,
            'fork_request' => $this->fork_request === null ? null : ['repo' => $this->fork_request['repo']],
            'publish_once' => $this->publish_once,
            'two_way' => $this->two_way,
            'conflicts' => $this->visibleConflicts($request),
            'repo' => $this->repo,
            'branch' => $this->branch,
            'path' => $this->path,
            'url' => $this->url(),
            'is_shared' => $this->is_shared,
            'credential_id' => $this->connector_credential_id,
            'account' => $this->credential?->name,
            'status' => $this->status->value,
            'last_error' => $this->last_error,
            'last_commit_sha' => $this->last_commit_sha,
            'last_synced_at' => $this->last_synced_at,
            'skills_count' => $this->skills_count,
            'created_at' => $this->created_at,
        ];
    }

    /**
     * Get the conflicts whose file contents the member may read: skill managers only, without others' private skills.
     *
     * @return list<array<string, mixed>>
     */
    private function visibleConflicts(Request $request): array
    {
        $user = $request->user();
        $conflicts = $this->sync_conflicts ?? [];

        if (! $user instanceof User || $conflicts === [] || ! $user->can('perform', [$request->route('workspace'), Permission::AgentSkillManage])) {
            return [];
        }

        $workspace = $request->route('workspace');
        $hidden = $this->resource instanceof SkillSource && $workspace instanceof Workspace
            ? $this->resource->skills()->withTrashed()->get()->reject(fn (Skill $skill): bool => $skill->isVisibleTo($user, $workspace))->pluck('source_path')->all()
            : [];

        return array_values(array_filter($conflicts, fn (array $conflict): bool => ! in_array($conflict['path'] ?? null, $hidden, true)));
    }
}
