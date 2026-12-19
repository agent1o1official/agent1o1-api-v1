<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workflows\PublishRequestStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\PublishRequestRequest;
use App\Http\Resources\Workflows\WorkflowPublishRequestResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowPublishRequest;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\PublishRequests;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** List, show and ask for reviews of a workflow's changes. */
final class WorkflowPublishRequestController extends Controller
{
    private const array SUMMARY = ['id', 'workspace_id', 'workflow_id', 'requested_by', 'status', 'notes', 'graph_fingerprint', 'base_version_id', 'reviewed_by', 'reviewed_at', 'review_notes', 'published_version_id', 'created_at', 'updated_at'];

    /** List the open request, with its reviewed copy, and the latest 50 decided ones. */
    public function index(Workspace $workspace, Workflow $workflow): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        $relations = ['requester:id,name', 'reviewer:id,name', 'baseVersion:id,version', 'publishedVersion:id,version'];
        $pending = $workflow->publishRequests()->where('status', PublishRequestStatus::Pending)->with($relations)->latest()->first()?->setRelation('workflow', $workflow);
        $history = $workflow->publishRequests()->select(self::SUMMARY)->whereNot('status', PublishRequestStatus::Pending)->with($relations)->latest()->limit(50)->get();

        return ApiResponse::success([
            'pending' => $pending instanceof WorkflowPublishRequest ? WorkflowPublishRequestResource::make($pending) : null,
            'history' => WorkflowPublishRequestResource::collection($history),
        ]);
    }

    /** Show one with its reviewed copy. */
    public function show(Workspace $workspace, Workflow $workflow, WorkflowPublishRequest $publishRequest): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);
        abort_if($workflow->workspace_id !== $workspace->id || $publishRequest->workflow_id !== $workflow->id, 404);

        return ApiResponse::success(['publish_request' => WorkflowPublishRequestResource::make($publishRequest->setRelation('workflow', $workflow)->load(['requester:id,name', 'reviewer:id,name', 'baseVersion:id,version', 'publishedVersion:id,version']))]);
    }

    /** Ask for a review of the draft. */
    public function store(PublishRequestRequest $request, Workspace $workspace, Workflow $workflow, #[CurrentUser] User $user, PublishRequests $publishRequests): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowPublish]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        $publishRequest = $publishRequests->request($workflow, $user, $request->filled('notes') ? $request->string('notes')->toString() : null);

        return ApiResponse::created(['publish_request' => WorkflowPublishRequestResource::make($publishRequest->setRelation('workflow', $workflow)->load('requester:id,name'))], 'Review requested.');
    }
}
