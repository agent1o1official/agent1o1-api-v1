<?php

declare(strict_types=1);

namespace App\Listeners\Approvals;

use App\Actions\Approvals\CloseApprovals;
use App\Enums\Approvals\ApprovalStatus;
use App\Events\Runs\RunCancelled;
use App\Models\Approvals\Approval;

/** Withdraw the approvals a cancelled run was waiting on. */
final readonly class WithdrawRunApprovals
{
    public function __construct(
        private CloseApprovals $closeApprovals,
    ) {}

    /** Handle the event. */
    public function handle(RunCancelled $event): void
    {
        $this->closeApprovals->handle(Approval::query()->where('run_id', $event->run->id), ApprovalStatus::Withdrawn, 'The run was cancelled.');
    }
}
