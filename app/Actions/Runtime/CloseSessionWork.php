<?php

declare(strict_types=1);

namespace App\Actions\Runtime;

use App\Actions\Approvals\CloseApprovals;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Runs\RunStatus;
use App\Events\Runs\RunCancelled;
use App\Models\Approvals\Approval;
use App\Models\Runs\Run;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Models\Runtime\Turn;
use App\Services\Integrations\Nodes\Cast;

/**
 * Settle what sessions about to be deleted still have open: pending decisions are withdrawn and running work cancelled.
 */
final readonly class CloseSessionWork
{
    /**
     * Create a new action instance.
     */
    public function __construct(private CloseApprovals $approvals) {}

    /**
     * Close the work of the sessions and of the tasks they handed to sub-agents.
     *
     * @param  list<string>  $sessionIds
     */
    public function handle(array $sessionIds, string $note): void
    {
        $ids = [...$sessionIds, ...Cast::strings(Session::query()->whereIn('parent_session_id', $sessionIds)->pluck('id')->all())];

        $this->approvals->handle(Approval::query()->whereIn('id', ToolCall::query()->whereIn('session_id', $ids)->whereNotNull('approval_id')->select('approval_id')), ApprovalStatus::Withdrawn, $note);

        // A run nobody can finish would hold back the schedule that started it.
        $runs = Run::query()->whereIn('id', Turn::query()->whereIn('session_id', $ids)->whereNotNull('run_id')->select('run_id'))->whereIn('status', RunStatus::inFlight())->get();

        foreach ($runs as $run) {
            $run->update(['status' => RunStatus::Cancelled, 'finished_at' => now()]);
            event(new RunCancelled($run));
        }
    }
}
