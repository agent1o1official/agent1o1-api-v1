<?php

declare(strict_types=1);

namespace App\Notifications\Approvals;

use App\Enums\Approvals\ApprovalSource;
use App\Enums\Notifications\NotificationType;
use App\Models\Approvals\Approval;
use App\Notifications\AppNotification;

/** Tell an approver a decision is waiting on them. */
final class ApprovalNeeded extends AppNotification
{
    public function __construct(Approval $approval)
    {
        parent::__construct(
            type: $approval->source === ApprovalSource::WorkflowStep ? NotificationType::RunApprovalRequested : NotificationType::AgentActionApprovalRequested,
            title: "Approval needed in {$approval->workspace->name}",
            body: $approval->summary === null ? $approval->title : "{$approval->title}\n{$approval->summary}",
            data: array_filter(['approval_id' => $approval->id, 'run_id' => $approval->run_id, 'node_run_id' => $approval->node_run_id, 'source' => $approval->source->value]),
            workspaceId: $approval->workspace_id,
        );
    }

    /** Get a key that makes one approval asked for once. */
    public function idempotencyKey(): ?string
    {
        $approvalId = $this->data['approval_id'] ?? null;

        return is_string($approvalId) ? "approval:{$approvalId}" : null;
    }
}
