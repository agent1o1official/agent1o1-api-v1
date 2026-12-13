<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\PinWorkflowNodeRequest;
use App\Http\Resources\Workflows\WorkflowNodeResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runs\NodeRun;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Pin data to a step, to stand in for its output while building, or take the pin off. */
final class WorkflowNodePinController extends Controller
{
    /** Pin data given outright, or a past run's output of this workflow. */
    public function store(PinWorkflowNodeRequest $request, Workspace $workspace, Workflow $workflow, WorkflowNode $node, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($workflow->workspace_id !== $workspace->id || $node->workflow_id !== $workflow->id, 404);

        $data = $request->filled('node_run_id')
            ? NodeRun::query()->whereKey($request->string('node_run_id')->toString())->whereHas('run', fn (Builder $runs): Builder => $runs->where('workflow_id', $workflow->id))->firstOrFail()->output ?? []
            : $request->array('data');

        $node->forceFill(['pinned_data' => $data, 'pinned_at' => now(), 'pinned_by' => $user->id])->save();
        $workflow->forceFill(['has_unpublished_changes' => true])->save();

        return ApiResponse::success(['node' => WorkflowNodeResource::make($node)], 'Node data pinned successfully.');
    }

    /** Take the pin off. */
    public function destroy(Workspace $workspace, Workflow $workflow, WorkflowNode $node): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($workflow->workspace_id !== $workspace->id || $node->workflow_id !== $workflow->id, 404);

        $node->forceFill(['pinned_data' => null, 'pinned_at' => null, 'pinned_by' => null])->save();
        $workflow->forceFill(['has_unpublished_changes' => true])->save();

        return ApiResponse::success(['node' => WorkflowNodeResource::make($node)], 'Node unpinned successfully.');
    }
}
