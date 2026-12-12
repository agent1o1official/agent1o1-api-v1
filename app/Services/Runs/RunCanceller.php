<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Events\Runs\RunCancelled;
use App\Models\Auth\User;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use Illuminate\Support\Facades\DB;

/**
 * Stop a run, its steps still going, and every run it started.
 *
 * RunCancelled tells the engine and Approvals; a run already over is left alone.
 */
final class RunCanceller
{
    /** Cancel the run and its children. */
    public function cancel(Run $run, ?User $cancelledBy = null): Run
    {
        $cancelled = DB::transaction(function () use ($run): ?Run {
            $locked = Run::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                return null;
            }

            $this->settleInFlightNodeRuns($locked);
            $locked->forceFill(['status' => RunStatus::Cancelled, 'error' => 'Run cancelled.', 'finished_at' => now()])->save();

            return $locked;
        });

        if ($cancelled === null) {
            return $run->refresh();
        }

        foreach ($cancelled->childRuns()->whereIn('status', RunStatus::inFlight())->get() as $child) {
            $this->cancel($child, $cancelledBy);
        }

        event(new RunCancelled($cancelled, $cancelledBy));

        return $cancelled;
    }

    /** Mark the run's steps still going as cancelled. */
    public function settleInFlightNodeRuns(Run $run): void
    {
        foreach ($run->nodeRuns()->whereIn('status', NodeRunStatus::inFlight())->get() as $nodeRun) {
            $nodeRun->forceFill(['status' => NodeRunStatus::Cancelled, 'finished_at' => now(), 'callback_token' => null])->save();
        }
    }

    /** Cancel the runs a step started, such as a loop's iterations. */
    public function cancelChildRunsOf(NodeRun $nodeRun, ?User $cancelledBy = null): void
    {
        foreach (Run::query()->where('parent_node_id', $nodeRun->id)->whereIn('status', RunStatus::inFlight())->get() as $child) {
            $this->cancel($child, $cancelledBy);
        }
    }
}
