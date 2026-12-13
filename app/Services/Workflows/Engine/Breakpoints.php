<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Workflows\RunNotContinuable;
use App\Jobs\Workflows\ExecuteNodeJob;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Services\Runs\RunCanceller;
use Illuminate\Support\Facades\DB;

/**
 * Stop a debug run before the steps someone marked, or before every step once they choose to step through.
 *
 * Only a manual top-level run stops, so a live automation never waits for a
 * debugger. A stopped step holds the settings it would run with; a run left
 * stopped is cancelled after a while.
 */
final readonly class Breakpoints
{
    public const int IDLE_MINUTES = 30;

    /** Determine whether the run stops before this step. */
    public function shouldPause(Run $run, NodeRun $nodeRun): bool
    {
        if ($run->trigger_type !== 'manual' || $run->parent_run_id !== null) {
            return false;
        }

        return $run->step_through || in_array($nodeRun->key, $run->breakpoints ?? [], true);
    }

    /**
     * Park a pending step, keeping the settings it would run with; false when it was claimed meanwhile.
     *
     * @param  array<string, mixed>  $config
     */
    public function pause(NodeRun $nodeRun, array $config): bool
    {
        return $nodeRun->transitionFrom([NodeRunStatus::Pending], ['status' => NodeRunStatus::Paused, 'output' => ['paused_at_breakpoint' => true, 'config' => $config]]);
    }

    /**
     * Let every stopped step carry on, to the next breakpoint or one step at a time, and count them.
     *
     * @throws RunNotContinuable
     */
    public function resume(Run $run, bool $stepThrough): int
    {
        $released = DB::transaction(function () use ($run, $stepThrough): array {
            $locked = Run::query()->whereKey($run->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isTerminal()) {
                throw RunNotContinuable::finished();
            }

            $paused = $locked->nodeRuns()->where('status', NodeRunStatus::Paused)->get();

            if ($paused->isEmpty()) {
                throw RunNotContinuable::notPaused();
            }

            $locked->forceFill(['step_through' => $stepThrough])->save();

            return $paused->filter(fn (NodeRun $nodeRun): bool => $nodeRun->transitionFrom([NodeRunStatus::Paused], ['status' => NodeRunStatus::Pending, 'output' => null]))->values()->all();
        });

        foreach ($released as $nodeRun) {
            dispatch(new ExecuteNodeJob($nodeRun->id, pastBreakpoint: true));
        }

        return count($released);
    }

    /** Cancel runs left stopped for too long, and count them. */
    public function cancelIdle(RunCanceller $canceller): int
    {
        $runIds = NodeRun::query()->where('status', NodeRunStatus::Paused)->where('updated_at', '<', now()->subMinutes(self::IDLE_MINUTES))->distinct()->pluck('run_id');
        $cancelled = 0;

        foreach (Run::query()->whereIn('id', $runIds)->whereIn('status', RunStatus::inFlight())->get() as $run) {
            $canceller->cancel($run);
            $cancelled++;
        }

        return $cancelled;
    }
}
