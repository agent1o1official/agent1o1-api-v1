<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\ReplaceWorkflowGraph;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\ReplaceGraphRequest;
use App\Http\Resources\Workflows\WorkflowResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Save the draft graph as the canvas autosaves it. */
final class WorkflowGraphController extends Controller
{
    /** Replace the draft. */
    public function update(ReplaceGraphRequest $request, Workspace $workspace, Workflow $workflow, ReplaceWorkflowGraph $replaceGraph): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        $replaceGraph->handle($workflow, $request->graph(), $request->filled('base_version') ? $request->integer('base_version') : null);

        return ApiResponse::success(['workflow' => WorkflowResource::make($workflow->fresh(['nodes', 'edges']))], 'Draft saved.');
    }
}
