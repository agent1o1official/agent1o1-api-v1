<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workflows\PublishRequestStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Workflows\WorkflowPublishRequestResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\WorkflowPublishRequest;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** List the workspace's open review requests, oldest first, for the review queue. */
final class PublishRequestController extends Controller
{
    /** List them. */
    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);

        $requests = WorkflowPublishRequest::query()
            ->select(['id', 'workspace_id', 'workflow_id', 'requested_by', 'status', 'notes', 'base_version_id', 'reviewed_at', 'review_notes', 'created_at'])
            ->whereBelongsTo($workspace)
            ->where('status', PublishRequestStatus::Pending)
            // A trashed Playbook's request waits until it is restored.
            ->whereHas('workflow')
            ->with(['workflow:id,name', 'requester:id,name', 'baseVersion:id,version'])
            ->oldest()
            ->orderBy('id')
            ->cursorPaginate(min(100, max(1, $request->integer('per_page', 25))))
            ->withQueryString();

        return ApiResponse::cursorPaginated(WorkflowPublishRequestResource::collection($requests));
    }
}
