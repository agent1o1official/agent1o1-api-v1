<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\MoveWorkflowsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Move workflows between folders. */
final class FolderWorkflowController extends Controller
{
    /** Move them into a folder, or out of every folder. */
    public function store(MoveWorkflowsRequest $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);

        Workflow::query()->where('workspace_id', $workspace->id)->whereIn('id', $request->array('workflow_ids'))->update(['folder_id' => $request->input('folder_id')]);

        return ApiResponse::success(message: 'Workflows moved.');
    }
}
