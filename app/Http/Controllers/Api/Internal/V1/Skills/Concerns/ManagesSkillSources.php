<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills\Concerns;

use App\Enums\Workspaces\Permission;
use App\Http\Responses\ApiResponse;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use PDOException;
use RuntimeException;

/** Check access to a workspace's skill repositories, and answer GitHub failures as errors the member can read. */
trait ManagesSkillSources
{
    /** Stop unless the member may manage skills, and the source is the workspace's. */
    protected function authorizeSource(Workspace $workspace, ?SkillSource $source = null): void
    {
        Gate::authorize('perform', [$workspace, Permission::AgentSkillManage]);

        abort_if($source instanceof SkillSource && $source->workspace_id !== $workspace->id, 404);
    }

    /**
     * Run a GitHub step, answering a failure with its message.
     *
     * @param  Closure(): JsonResponse  $step
     */
    protected function onGitHub(Closure $step): JsonResponse
    {
        try {
            return $step();
        } catch (PDOException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }
}
