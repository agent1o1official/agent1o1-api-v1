<?php

declare(strict_types=1);

namespace App\Listeners\Approvals;

use App\Actions\Approvals\CloseApprovals;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Approvals\ApprovalStatus;
use App\Events\Runs\RunCancelled;
use App\Events\Runs\RunFailed;
use App\Models\Approvals\Approval;

/** Withdraw the approvals a cancelled or failed run was waiting on. */
final readonly class WithdrawRunApprovals
{
    public function __construct(
        private CloseApprovals $closeApprovals,
    ) {}

    /** Handle the event. */
    public function handle(RunCancelled|RunFailed $event): void
    {
        $approvals = Approval::query()->where('run_id', $event->run->id);
        // Decisions Orb or an agent asked for in the background outlive a failed run; a workflow step's can't.
        $approvals = $event instanceof RunFailed ? $approvals->where('source', ApprovalSource::WorkflowStep) : $approvals;

        $this->closeApprovals->handle($approvals, ApprovalStatus::Withdrawn, $event instanceof RunFailed ? 'The run failed.' : 'The run was cancelled.');
    }
}
