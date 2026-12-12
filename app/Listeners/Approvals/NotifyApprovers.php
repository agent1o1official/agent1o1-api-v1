<?php

declare(strict_types=1);

namespace App\Listeners\Approvals;

use App\Actions\Notifications\SendNotification;
use App\Events\Approvals\ApprovalRequested;
use App\Notifications\Approvals\ApprovalNeeded;

/** Tell the people who may decide an approval that it is waiting: its named approvers, or the owners and admins. */
final readonly class NotifyApprovers
{
    public function __construct(
        private SendNotification $sendNotification,
    ) {}

    /** Handle the event. */
    public function handle(ApprovalRequested $event): void
    {
        $approval = $event->approval;
        $workspace = $approval->workspace;

        $recipients = $approval->approver_ids === null || $approval->approver_ids === []
            ? $workspace->ownersAndAdmins()
            : $workspace->users()->whereIn('users.id', $approval->approver_ids)->get();

        $this->sendNotification->handle($recipients, new ApprovalNeeded($approval));
    }
}
