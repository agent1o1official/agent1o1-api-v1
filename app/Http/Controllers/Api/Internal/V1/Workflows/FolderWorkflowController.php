<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\MoveWorkflows;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\MoveWorkflowsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Move workflows between folders. */
final class FolderWorkflowController extends Controller
{
    /** Move them into a folder, or out of every folder. */
    public function store(MoveWorkflowsRequest $request, Workspace $workspace, MoveWorkflows $move): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);

        $move->handle($workspace, $request->array('workflow_ids'), $request->filled('folder_id') ? $request->string('folder_id')->toString() : null);

        return ApiResponse::success(message: 'Workflows moved.');
    }
}
