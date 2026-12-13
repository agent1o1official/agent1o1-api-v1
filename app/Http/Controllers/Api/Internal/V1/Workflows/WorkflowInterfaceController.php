<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\UpdateWorkflowInterfaceRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\WorkflowInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show and declare a workflow's run form. */
final class WorkflowInterfaceController extends Controller
{
    /** Show the form, what it returns, and whether it can run. */
    public function show(Workspace $workspace, Workflow $workflow, WorkflowInterface $interface): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['interface' => [...$interface->describe($workflow), 'outputs' => $interface->outputs($workflow), 'workflow_id' => $workflow->id, 'published' => $workflow->isPublished()]]);
    }

    /** Declare the fields; an empty list removes the declaration so the form is read from the graph again. */
    public function update(UpdateWorkflowInterfaceRequest $request, Workspace $workspace, Workflow $workflow, WorkflowInterface $interface): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        $fields = $request->array('fields');
        $workflow->update(['input_schema' => $fields === [] ? null : ['fields' => $fields]]);

        return ApiResponse::success(['interface' => $interface->describe($workflow->refresh())], 'Interface updated successfully.');
    }
}
