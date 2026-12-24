<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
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

/** Take back one's own request for a review. */
final class PublishRequestWithdrawalController extends Controller
{
    /** Withdraw it. */
    public function store(Workspace $workspace, Workflow $workflow, WorkflowPublishRequest $publishRequest, #[CurrentUser] User $user, PublishRequests $publishRequests): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);
        abort_if($workflow->workspace_id !== $workspace->id || $publishRequest->workflow_id !== $workflow->id, 404);

        $withdrawn = $publishRequests->withdraw($publishRequest, $user);

        return ApiResponse::success(['publish_request' => WorkflowPublishRequestResource::make($withdrawn->setRelation('workflow', $workflow))], 'Review request withdrawn.');
    }
}
