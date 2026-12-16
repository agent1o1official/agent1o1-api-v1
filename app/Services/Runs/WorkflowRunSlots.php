<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Enums\Runs\RunStatus;
use App\Exceptions\Runs\TooManyRunningWorkflows;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Keep a workspace within its plan's limit on workflow runs going at the same time.
 *
 * Only top-level workflow runs take a slot: a loop's or sub-workflow's child runs belong to a run that already holds one,
 * and agent work shares the runs table without being a workflow.
 */
final readonly class WorkflowRunSlots
{
    /** Determine whether the workspace has used every slot its plan gives. */
    public function atLimit(Workspace $workspace): bool
    {
        $max = $workspace->currentPlan()?->maxConcurrentRuns();

        return $max !== null && $this->inFlight($workspace) >= $max;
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
            if ($this->inFlight($workspace) >= $max) {
                throw new TooManyRunningWorkflows($max);
            }

            return $start();
        });
    }

    /** Count the workspace's top-level workflow runs that haven't finished. */
    private function inFlight(Workspace $workspace): int
    {
        return Run::query()
            ->where('workspace_id', $workspace->id)
            ->where('runnable_type', Run::WORKFLOW_RUNNABLE)
            ->whereNull('parent_run_id')
            ->whereIn('status', [RunStatus::Pending, RunStatus::Running])
            ->count();
    }
}
