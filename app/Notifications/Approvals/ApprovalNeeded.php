<?php

declare(strict_types=1);

namespace App\Notifications\Approvals;

use App\Enums\Approvals\ApprovalSource;
use App\Enums\Notifications\NotificationType;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Notifications\AppNotification;
use App\Services\Approvals\ApprovalLinks;
use Illuminate\Notifications\Messages\MailMessage;
use Override;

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

    /**
     * Get the email, whose button lets the person approve or reject right away when the app isn't needed to answer.
     */
    #[Override]
    public function toMail(object $notifiable): MailMessage
    {
        $mail = parent::toMail($notifiable);
        $approvalId = $this->data['approval_id'] ?? null;
        $approval = is_string($approvalId) ? Approval::query()->find($approvalId) : null;
        $link = $notifiable instanceof User && $approval instanceof Approval ? ApprovalLinks::decide($approval, $notifiable) : null;

        if ($link === null) {
            return $mail;
        }

        $inApp = $mail->actionUrl;
        $mail->actionText = 'Approve or reject';
        $mail->actionUrl = $link;

        return $inApp === null ? $mail : $mail->line("You can also [open it in the app]({$inApp}).");
    }

    /** Get a key that makes one approval asked for once. */
    public function idempotencyKey(): ?string
    {
        $approvalId = $this->data['approval_id'] ?? null;

        return is_string($approvalId) ? "approval:{$approvalId}" : null;
    }
}
