<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Exceptions\Runs\TooManyRunningWorkflows;
use App\Models\Workspaces\Workspace;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Keep a workspace within its plan's limit on workflow runs going at the same time.
 *
 * Only top-level workflow runs take a slot: a loop's or sub-workflow's child runs belong to a run that already holds one,
 * and agent work shares the runs table without being a workflow. A run that only waits (RunActivity) gives its slot up
 * until it moves on, so one unanswered approval or long delay can't hold up the workspace.
 */
final readonly class WorkflowRunSlots
{
    /** Create a new service instance. */
    public function __construct(private RunActivity $activity) {}

    /** Determine whether the workspace has used every slot its plan gives. */
    public function atLimit(Workspace $workspace): bool
    {
        $max = $workspace->currentPlan()?->maxConcurrentRuns();

        return $max !== null && $this->activity->working($workspace, $max) >= $max;
    }

    /**
     * Run the callback, which starts a run, only while a slot is free.
     *
     * The check and the start share a per-workspace lock, so parallel starts can't all pass before any of them has made its run.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $start
     *
     * @return TResult
     *
     * @throws TooManyRunningWorkflows
     */
    public function claim(Workspace $workspace, Closure $start): mixed
    {
        $max = $workspace->currentPlan()?->maxConcurrentRuns();

        if ($max === null) {
            return $start();
        }

        return Cache::lock("workflow-run-start:{$workspace->id}", 10)->block(5, function () use ($workspace, $max, $start): mixed {
            if ($this->activity->working($workspace, $max) >= $max) {
                throw new TooManyRunningWorkflows($max);
            }

            return $start();
        });
    }
}
