<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Jobs\Workflows\ExecuteNodeJob;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\Diagnostics\NodeTester;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Find workflow runs nothing is moving any more, because their jobs were lost with the queue or a worker, and move them on.
 *
 * Every nudge is safe when the job wasn't lost after all: a step is claimed once, and deciding what follows it again
 * creates nothing twice. One run that can't be helped never keeps the others from it. Work left longer than a day is not
 * begun again, so a run that stalled last week doesn't send its emails today; its run is failed instead.
 */
final readonly class StalledRuns
{
    public function __construct(private LostJobRecovery $recovery, private StepFailureHandler $failures) {}

    /** Move them on, and count the nudges. */
    public function recover(): int
    {
        return $this->interruptedSteps() + $this->unstartedSteps() + $this->unfollowedSteps() + $this->idleRuns() + $this->unfinishedStepTests();
    }

    /** Settle steps left running whose worker is gone; Loop and Sub-workflow steps only once nothing they started is going on. */
    private function interruptedSteps(): int
    {
        $steps = $this->steps()->where('status', NodeRunStatus::Running)->where('started_at', '<', $this->cutoff())->where(fn (Builder $query): Builder => $query
            ->whereNotIn('type', ['loop', 'subflow'])
            ->orWhere(fn (Builder $query): Builder => $query->where('updated_at', '<', $this->cutoff())->whereDoesntHave('childRuns', fn (Builder $runs): Builder => $runs->whereIn('status', RunStatus::inFlight()))->whereDoesntHave('childRuns', fn (Builder $runs): Builder => $runs->where('finished_at', '>', $this->cutoff()))));

        return $this->each($steps, function (NodeRun $step): void {
            if (! in_array($step->type, ['loop', 'subflow'], true) && $step->started_at?->isBefore($this->oldest()) === true) {
                $this->abandon($step->run);

                return;
            }

            $this->recovery->interrupted($step);
        });
    }

    /** Queue steps again that never began, giving a retry its time to wait. */
    private function unstartedSteps(): int
    {
        return $this->each($this->steps()->where('status', NodeRunStatus::Pending)->where('updated_at', '<', $this->cutoff()), function (NodeRun $step): bool {
            if ($step->updated_at?->isBefore($this->oldest()) === true) {
                $this->abandon($step->run);

                return true;
            }

            if ($step->updated_at?->addSeconds(StepFailureHandler::longestWait($step))->isAfter($this->cutoff()) ?? false) {
                return false;
            }

            $step->touch();
            dispatch(new ExecuteNodeJob($step->id));

            return true;
        });
    }

    /** Decide again what follows steps that settled without it, or fail their run, once a Delay's time has passed. */
    private function unfollowedSteps(): int
    {
        return $this->each($this->steps()->where('pending_advance', true)->where('updated_at', '<', $this->cutoff()), function (NodeRun $step): bool {
            $due = $step->type === WorkflowRunner::DELAY ? $step->finished_at?->addSeconds(Cast::int($step->output['seconds'] ?? 0)) : $step->updated_at;

            if ($due?->isAfter($this->cutoff())) {
                return false;
            }

            if ($due?->isBefore($this->oldest())) {
                $this->abandon($step->run);

                return true;
            }

            if ($step->status === NodeRunStatus::Failed && ! $step->carried_over) {
                $this->failures->routeFailureOrFailRun($step->run, $step, RunGraph::of($step->run));
            } else {
                DispatchNextNodesJob::afterSettling($step->run_id, $step->id);
            }

            return true;
        });
    }

    /** Start runs again that never began, and decide again where runs stand that have nothing left going on. */
    private function idleRuns(): int
    {
        $runs = Run::query()
            ->where('status', RunStatus::Running)
            ->where('runnable_type', Run::WORKFLOW_RUNNABLE)
            ->whereNotNull('workflow_version_id')
            ->where('started_at', '<', $this->cutoff())
            ->whereDoesntHave('nodeRuns', fn (Builder $steps): Builder => $steps->where(fn (Builder $query): Builder => $query->whereIn('status', NodeRunStatus::inFlight())->orWhere('pending_advance', true)->orWhere('updated_at', '>', $this->cutoff())));
        $nudged = 0;

        foreach ($runs->lazyById(100) as $run) {
            $nudged += $this->attempt(fn (): bool => $this->nudge($run)) ? 1 : 0;
        }

        return $nudged;
    }

    /** Fail step tests whose request died before they finished, so they don't hold a run slot for ever. */
    private function unfinishedStepTests(): int
    {
        $runs = Run::query()->where('status', RunStatus::Running)->where('trigger_type', NodeTester::TRIGGER_TYPE)->where('started_at', '<', $this->cutoff());
        $failed = 0;

        foreach ($runs->lazyById(100) as $run) {
            $failed += $this->attempt(function () use ($run): bool {
                $this->abandon($run);

                return true;
            }) ? 1 : 0;
        }

        return $failed;
    }

    /** Fail a run over the failed step that should have, or else go over what every settled step leads to. */
    private function nudge(Run $run): bool
    {
        if ($run->started_at?->isBefore($this->oldest()) === true && ! $run->nodeRuns()->where('updated_at', '>=', $this->oldest())->exists()) {
            $this->abandon($run);

            return true;
        }

        $graph = RunGraph::of($run);
        $settled = $run->nodeRuns()->whereIn('status', [NodeRunStatus::Completed, NodeRunStatus::Failed])->oldest()->oldest('id')->get();
        $fatal = $settled->first(fn (NodeRun $step): bool => $step->status === NodeRunStatus::Failed && ! $step->carried_over && ! RunGraph::handlesError($graph, $step->key) && ! RunGraph::carriesOn($graph, $step->key));

        if ($fatal instanceof NodeRun) {
            $this->failures->failRun($run, $fatal->error ?? 'A step failed.');

            return true;
        }

        $run->nodeRuns()->whereKey($settled->modelKeys())->update(['pending_advance' => true]);
        dispatch(new DispatchNextNodesJob($run->id));

        foreach ($settled as $step) {
            dispatch(new DispatchNextNodesJob($run->id, $step->id));
        }

        return true;
    }

    /** Fail a run that stalled too long ago to carry on, so it doesn't hold its place forever. */
    private function abandon(Run $run): void
    {
        $this->failures->failRun($run, 'The run stalled for too long, so it was stopped.');
    }

    /**
     * Get the steps of workflow runs still going.
     *
     * @return Builder<NodeRun>
     */
    private function steps(): Builder
    {
        return NodeRun::query()->with('run')->whereHas('run', fn (Builder $runs): Builder => $runs->where('status', RunStatus::Running)->where('runnable_type', Run::WORKFLOW_RUNNABLE)->whereNotNull('workflow_version_id'));
    }

    /**
     * Do something for each step, and count those it was done for.
     *
     * @param  Builder<NodeRun>  $steps
     * @param  callable(NodeRun): (bool|void)  $nudge
     */
    private function each(Builder $steps, callable $nudge): int
    {
        $count = 0;

        foreach ($steps->lazyById(100) as $step) {
            $count += $this->attempt(fn (): bool => $nudge($step) !== false) ? 1 : 0;
        }

        return $count;
    }

    /**
     * Try a nudge, reporting one that can't be made.
     *
     * @param  callable(): bool  $nudge
     */
    private function attempt(callable $nudge): bool
    {
        try {
            return $nudge();
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Get the moment before which something lost is no longer wanted. */
    private function oldest(): CarbonImmutable
    {
        return CarbonImmutable::now()->subHours(config()->integer('workflows.give_up_after_hours'));
    }

    /** Get the moment before which something still not done counts as lost. */
    private function cutoff(): CarbonImmutable
    {
        return CarbonImmutable::now()->subMinutes(config()->integer('workflows.lost_after_minutes'));
    }
}
