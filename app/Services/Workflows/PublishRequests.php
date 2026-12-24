<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Actions\Notifications\SendNotification;
use App\Actions\Workflows\PublishWorkflow;
use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workflows\PublishRequestStatus;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Permission;
use App\Enums\Workspaces\Role;
use App\Exceptions\Workflows\PublishReviewRefused;
use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowPublishRequest;
use App\Models\Workspaces\Workspace;
use App\Notifications\Workflows\PublishRequestDecided;
use App\Notifications\Workflows\PublishReviewRequested;
use App\Services\Workflows\Validation\GraphValidator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Review before publishing: in a workspace that requires it, a draft goes live only when someone other than its requester approves it.
 *
 * The draft is copied into the request, so approving publishes exactly what was
 * reviewed. One request is open per workflow; asking again replaces it.
 */
final readonly class PublishRequests
{
    public function __construct(
        private GraphValidator $validator,
        private PublishWorkflow $publish,
        private RecordAuditEvent $audit,
        private SendNotification $notify,
    ) {}

    /**
     * Ask for a review of the current draft.
     *
     * @throws WorkflowInvalid
     */
    public function request(Workflow $workflow, User $requester, ?string $notes): WorkflowPublishRequest
    {
        $workspace = $workflow->workspace;

        throw_unless($workspace->requiresPublishApproval(), PublishReviewRefused::class, 'This workspace publishes changes directly, so there is nothing to request.');
        throw_if($workflow->isPublished() && ! $workflow->has_unpublished_changes, PublishReviewRefused::class, "There's nothing to review: the draft is the same as the live version.");

        $publishRequest = DB::transaction(function () use ($workflow, $requester, $notes): WorkflowPublishRequest {
            Workflow::query()->whereKey($workflow->id)->lockForUpdate()->firstOrFail();

            $graph = $workflow->draftGraph();
            $issues = $this->validator->issues($graph['nodes'], $graph['edges'], $workflow->workspace_id, $workflow->id);

            if ($issues !== []) {
                throw new WorkflowInvalid($issues);
            }

            $workflow->publishRequests()->where('status', PublishRequestStatus::Pending)->lockForUpdate()->update(['status' => PublishRequestStatus::Superseded]);

            return $workflow->publishRequests()->create([
                'workspace_id' => $workflow->workspace_id,
                'requested_by' => $requester->id,
                'status' => PublishRequestStatus::Pending,
                'notes' => filled($notes) ? $notes : null,
                'graph' => $graph,
                'editor_graph' => $workflow->editorGraph(),
                'graph_fingerprint' => Workflow::fingerprintOf($graph),
                'base_version_id' => $workflow->current_version_id,
            ]);
        });

        $this->audit->handle($workspace, AuditAction::PublishRequestCreated, $publishRequest, ['workflow_id' => $workflow->id, 'workflow_name' => $workflow->name]);
        $this->notify->handle($this->approvers($workspace)->reject(fn (User $user): bool => $user->is($requester)), new PublishReviewRequested($publishRequest));

        return $publishRequest;
    }

    /**
     * Publish the reviewed copy; if it no longer validates, nothing changes and the request stays open.
     *
     * @throws WorkflowInvalid
     */
    public function approve(WorkflowPublishRequest $publishRequest, User $reviewer, ?string $reviewNotes): WorkflowPublishRequest
    {
        $this->ensureCanReview($publishRequest, $reviewer);

        $publishRequest = DB::transaction(function () use ($publishRequest, $reviewer, $reviewNotes): WorkflowPublishRequest {
            $locked = $this->lockPending($publishRequest);
            $workflow = $locked->workflow;
            $version = $this->publish->publishGraph($workflow, $locked->graph, $locked->editor_graph, $locked->notes, $locked->requester ?? $reviewer);

            if ($workflow->publishFingerprint() !== $locked->graph_fingerprint) {
                $workflow->forceFill(['has_unpublished_changes' => true])->save();
            }

            $locked->forceFill([
                'status' => PublishRequestStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_notes' => filled($reviewNotes) ? $reviewNotes : null,
                'published_version_id' => $version->id,
            ])->save();

            return $locked;
        });

        $this->decided($publishRequest, $reviewer, AuditAction::PublishRequestApproved);

        return $publishRequest;
    }

    /** Turn the request down. */
    public function reject(WorkflowPublishRequest $publishRequest, User $reviewer, ?string $reviewNotes): WorkflowPublishRequest
    {
        $this->ensureCanReview($publishRequest, $reviewer);

        $publishRequest = DB::transaction(function () use ($publishRequest, $reviewer, $reviewNotes): WorkflowPublishRequest {
            $locked = $this->lockPending($publishRequest);
            $locked->forceFill([
                'status' => PublishRequestStatus::Rejected,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_notes' => filled($reviewNotes) ? $reviewNotes : null,
            ])->save();

            return $locked;
        });

        $this->decided($publishRequest, $reviewer, AuditAction::PublishRequestRejected);

        return $publishRequest;
    }

    /** Take back one's own request. */
    public function withdraw(WorkflowPublishRequest $publishRequest, User $user): WorkflowPublishRequest
    {
        throw_unless($publishRequest->requested_by === $user->id, PublishReviewRefused::class, 'Only the person who asked for this review can withdraw it.', 403);

        $publishRequest = DB::transaction(function () use ($publishRequest): WorkflowPublishRequest {
            $locked = $this->lockPending($publishRequest);
            $locked->forceFill(['status' => PublishRequestStatus::Withdrawn])->save();

            return $locked;
        });

        $this->audit->handle($publishRequest->workspace, AuditAction::PublishRequestWithdrawn, $publishRequest, ['workflow_id' => $publishRequest->workflow_id]);

        return $publishRequest;
    }

    /** Determine whether the user may decide the request: someone who can approve, other than its requester. */
    public function canReview(WorkflowPublishRequest $publishRequest, User $user): bool
    {
        return $publishRequest->requested_by !== $user->id
            && $publishRequest->workspace->allows($user, Permission::WorkflowApprovePublish);
    }

    /**
     * Get everyone whose role lets them approve a change.
     *
     * @return Collection<int, User>
     */
    public function approvers(Workspace $workspace): Collection
    {
        $roles = array_values(array_map(fn (Role $role): string => $role->value, array_filter(Role::cases(), fn (Role $role): bool => $role->has(Permission::WorkflowApprovePublish))));

        return $workspace->users()->wherePivotIn('role', $roles)->get();
    }

    /** Refuse a reviewer who asked for it, or who can't approve. */
    private function ensureCanReview(WorkflowPublishRequest $publishRequest, User $reviewer): void
    {
        throw_if($publishRequest->requested_by === $reviewer->id, PublishReviewRefused::class, "You can't review your own request. Ask another admin, or withdraw it.", 403);
        throw_unless($this->canReview($publishRequest, $reviewer), PublishReviewRefused::class, 'Only workspace admins and owners can review changes.', 403);
    }

    /** Lock the request, refusing one already decided. */
    private function lockPending(WorkflowPublishRequest $publishRequest): WorkflowPublishRequest
    {
        $locked = WorkflowPublishRequest::query()->lockForUpdate()->findOrFail($publishRequest->id);

        throw_unless($locked->isPending(),
            PublishReviewRefused::class,
            match ($locked->status) {
                PublishRequestStatus::Approved => 'This request was already approved.',
                PublishRequestStatus::Rejected => 'This request was already rejected.',
                PublishRequestStatus::Withdrawn => 'This request was withdrawn.',
                default => 'A newer request replaced this one.',
            });

        return $locked;
    }

    /** Record the decision and tell whoever asked. */
    private function decided(WorkflowPublishRequest $publishRequest, User $reviewer, AuditAction $action): void
    {
        $this->audit->handle($publishRequest->workspace, $action, $publishRequest, ['workflow_id' => $publishRequest->workflow_id, 'published_version_id' => $publishRequest->published_version_id]);

        $requester = $publishRequest->requester;

        if ($requester instanceof User && ! $requester->is($reviewer)) {
            $this->notify->handle([$requester], new PublishRequestDecided($publishRequest->load(['workflow', 'reviewer', 'publishedVersion'])));
        }
    }
}
