<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\SyncWorkflowTags;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\SyncWorkflowTagsRequest;
use App\Http\Resources\Workflows\WorkflowResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Set which tags label a workflow. */
final class WorkflowTagController extends Controller
{
    /** Replace its tags. */
    public function update(SyncWorkflowTagsRequest $request, Workspace $workspace, Workflow $workflow, SyncWorkflowTags $syncTags): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        $syncTags->handle($workflow, $request->array('tag_ids'));

        return ApiResponse::success(['workflow' => WorkflowResource::make($workflow->load('tags'))], 'Workflow tags updated.');
    }
}
