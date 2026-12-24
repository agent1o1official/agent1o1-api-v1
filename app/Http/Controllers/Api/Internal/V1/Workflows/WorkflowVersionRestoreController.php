<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\RestoreWorkflowVersion;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Workflows\WorkflowResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowVersion;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Copy a published version back into the draft. */
final class WorkflowVersionRestoreController extends Controller
{
    /** Restore it. */
    public function store(Workspace $workspace, Workflow $workflow, WorkflowVersion $version, RestoreWorkflowVersion $restore): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        abort_if($workflow->workspace_id !== $workspace->id || $version->workflow_id !== $workflow->id, 404);

        $restore->handle($workflow, $version);

        return ApiResponse::success(['workflow' => WorkflowResource::make($workflow->fresh(['nodes', 'edges']))], "Version {$version->version} restored to the draft.");
    }
}
