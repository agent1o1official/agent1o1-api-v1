<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\PublishWorkflow;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\PublishWorkflowRequest;
use App\Http\Resources\Workflows\WorkflowResource;
use App\Http\Resources\Workflows\WorkflowVersionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowVersion;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** List, show and publish a workflow's versions. */
final class WorkflowVersionController extends Controller
{
    /** List them, newest first, without their graphs. */
    public function index(Request $request, Workspace $workspace, Workflow $workflow): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowVersion]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        $versions = $workflow->versions()
            ->select(['id', 'workflow_id', 'version', 'notes', 'published_by', 'created_at'])
            ->with('publisher:id,name')
            ->withCount('runs')
            ->latest('version')
            ->orderByDesc('id')
            ->cursorPaginate(min(100, max(1, $request->integer('per_page', 25))))
            ->withQueryString();

        return ApiResponse::cursorPaginated(WorkflowVersionResource::collection($versions));
    }

    /** Show one with its graphs. */
    public function show(Workspace $workspace, Workflow $workflow, WorkflowVersion $version): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowVersion]);
        abort_if($workflow->workspace_id !== $workspace->id || $version->workflow_id !== $workflow->id, 404);

        return ApiResponse::success(['version' => WorkflowVersionResource::make($version->load('publisher:id,name')->loadCount('runs'))]);
    }

    /** Publish the draft as the next version. */
    public function store(PublishWorkflowRequest $request, Workspace $workspace, Workflow $workflow, #[CurrentUser] User $user, PublishWorkflow $publish): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowPublish]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        $version = $publish->handle($workflow, $request->filled('notes') ? $request->string('notes')->toString() : null, $user);

        return ApiResponse::created(['version' => WorkflowVersionResource::make($version), 'workflow' => WorkflowResource::make($workflow->fresh())], 'Workflow published successfully.');
    }
}
