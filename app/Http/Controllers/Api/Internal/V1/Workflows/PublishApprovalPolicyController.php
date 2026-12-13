<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Billing\Feature;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Billing\FeatureNotAvailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\UpdatePublishApprovalPolicyRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\PublishRequests;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Whether the workspace reviews workflow changes before they go live: readable by anyone who sees workflows, set by admins while the plan includes it. */
final class PublishApprovalPolicyController extends Controller
{
    public function __construct(
        private readonly PublishRequests $publishRequests,
    ) {}

    /** Show the policy. */
    public function show(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);

        return ApiResponse::success(['policy' => $this->policy($workspace, $user)]);
    }

    /** Switch review on or off. */
    public function update(UpdatePublishApprovalPolicyRequest $request, Workspace $workspace, #[CurrentUser] User $user, RecordAuditEvent $audit): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkspaceUpdate]);

        $enabled = $request->boolean('require_publish_approval');

        throw_if($enabled && ! $this->planIncludesApprovals($workspace), FeatureNotAvailable::class, Feature::WorkflowApprovals);

        if ($workspace->require_publish_approval !== $enabled) {
            $workspace->forceFill(['require_publish_approval' => $enabled])->save();
            $audit->handle($workspace, AuditAction::PublishApprovalPolicyUpdated, $workspace, ['require_publish_approval' => $enabled]);
        }

        return ApiResponse::success(['policy' => $this->policy($workspace, $user)], $enabled ? 'Changes now need a review before they go live.' : 'Changes can be published directly again.');
    }

    /**
     * Get the policy as the user sees it.
     *
     * @return array<string, bool|int>
     */
    private function policy(Workspace $workspace, User $user): array
    {
        $role = $workspace->roleOf($user);

        return [
            'require_publish_approval' => $workspace->require_publish_approval,
            'plan_includes_approvals' => $this->planIncludesApprovals($workspace),
            'requires_approval' => $workspace->requiresPublishApproval(),
            'can_manage' => $role?->has(Permission::WorkspaceUpdate) ?? false,
            'can_approve' => $role?->has(Permission::WorkflowApprovePublish) ?? false,
            'approver_count' => $this->publishRequests->approvers($workspace)->count(),
        ];
    }

    /** Determine whether the plan includes publish review. */
    private function planIncludesApprovals(Workspace $workspace): bool
    {
        return $workspace->currentPlan()?->hasFeature(Feature::WorkflowApprovals) ?? false;
    }
}
