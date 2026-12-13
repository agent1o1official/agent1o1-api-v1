<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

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

/** Approve or reject a request to publish a workflow's changes. */
final class PublishRequestDecisionController extends Controller
{
    /** Approve it, publishing the reviewed copy. */
    public function store(PublishRequestRequest $request, Workspace $workspace, Workflow $workflow, WorkflowPublishRequest $publishRequest, #[CurrentUser] User $user, PublishRequests $publishRequests): JsonResponse
    {
        $this->authorizeDecision($workspace, $workflow, $publishRequest);

        $decided = $publishRequests->approve($publishRequest, $user, $this->notes($request));

        return ApiResponse::success(['publish_request' => $this->resource($decided, $workflow)], 'Approved and published.');
    }

    /** Reject it. */
    public function destroy(PublishRequestRequest $request, Workspace $workspace, Workflow $workflow, WorkflowPublishRequest $publishRequest, #[CurrentUser] User $user, PublishRequests $publishRequests): JsonResponse
    {
        $this->authorizeDecision($workspace, $workflow, $publishRequest);

        $decided = $publishRequests->reject($publishRequest, $user, $this->notes($request));

        return ApiResponse::success(['publish_request' => $this->resource($decided, $workflow)], 'Changes rejected.');
    }

    /** Check the reviewer may approve here and the request belongs to the workflow. */
    private function authorizeDecision(Workspace $workspace, Workflow $workflow, WorkflowPublishRequest $publishRequest): void
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowApprovePublish]);
        abort_if($workflow->workspace_id !== $workspace->id || $publishRequest->workflow_id !== $workflow->id, 404);
    }

    /** Get the reviewer's notes, if any. */
    private function notes(PublishRequestRequest $request): ?string
    {
        return $request->filled('notes') ? $request->string('notes')->toString() : null;
    }

    /** Wrap the decided request. */
    private function resource(WorkflowPublishRequest $publishRequest, Workflow $workflow): WorkflowPublishRequestResource
    {
        return WorkflowPublishRequestResource::make($publishRequest->setRelation('workflow', $workflow)->load(['requester:id,name', 'reviewer:id,name', 'publishedVersion:id,version']));
    }
}
