<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\UpdateWorkflowFavoriteRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Star or unstar a workflow for yourself. */
final class WorkflowFavoriteController extends Controller
{
    /** Set the star. */
    public function update(UpdateWorkflowFavoriteRequest $request, Workspace $workspace, Workflow $workflow, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        if ($request->boolean('is_favorite')) {
            $workflow->favoritedByUsers()->syncWithoutDetaching([$user->id]);
        } else {
            $workflow->favoritedByUsers()->detach($user->id);
        }

        return ApiResponse::success(message: 'Workflow favorite updated.');
    }
}
