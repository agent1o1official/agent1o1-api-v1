<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tell whether a run is waiting on people or callbacks rather than working.
 *
 * A run whose own status says it is going is still waiting when every branch
 * left is blocked on an approval or a callback, including one inside a
 * sub-workflow or loop it started. Child runs are followed one level down.
 */
final class RunWaiting
{
    private const int DEPTH = 1;

    private const array HOLDING = [NodeRunStatus::AwaitingApproval, NodeRunStatus::AwaitingCallback];

    private const array NESTING = ['loop', 'subflow'];

    /** Determine whether the run is waiting. */
    public function isWaiting(Run $run, int $depth = self::DEPTH): bool
    {
        if (in_array($run->status, [RunStatus::AwaitingApproval, RunStatus::AwaitingCallback], true)) {
            return true;
        }

        if ($run->status !== RunStatus::Running) {
            return false;
        }

        $blocked = false;

        foreach ($run->nodeRuns()->get() as $step) {
            $holding = in_array($step->status, self::HOLDING, true);
            $nested = in_array($step->type, self::NESTING, true) && $depth > 0 && $this->childrenWaiting($step, $depth - 1);

            if ($holding || $nested) {
                $blocked = true;
            } elseif (in_array($step->status, [NodeRunStatus::Pending, NodeRunStatus::Running], true) || $step->pending_advance) {
                return false;
            }
        }

        return $blocked;
    }

    /**
     * Limit a query of runs to those waiting.
     *
     * @param  Builder<Run>  $runs
     */
    public function constrain(Builder $runs, int $depth = self::DEPTH): void
    {
        $runs->where(function (Builder $query) use ($depth): void {
            $query->whereIn('status', [RunStatus::AwaitingApproval, RunStatus::AwaitingCallback])
                ->orWhere(function (Builder $running) use ($depth): void {
                    $running->where('status', RunStatus::Running)
                        ->where(function (Builder $blocked) use ($depth): void {
                            $blocked->whereHas('nodeRuns', fn (Builder $steps): Builder => $steps->whereIn('status', self::HOLDING));

                            if ($depth > 0) {
                                $blocked->orWhereHas('nodeRuns', fn (Builder $steps) => $this->nestedWaiting($steps, $depth - 1));
                            }
                        })
                        ->whereDoesntHave('nodeRuns', function (Builder $steps) use ($depth): void {
                            $steps->where(fn (Builder $busy): Builder => $busy->whereIn('status', [NodeRunStatus::Pending, NodeRunStatus::Running])->orWhere('pending_advance', true))
                                ->when($depth > 0, fn (Builder $busy) => $busy->whereNot(fn (Builder $nested) => $this->nestedWaiting($nested, $depth - 1)));
                        });
                });
        });
    }

    /**
     * Limit steps to loops and sub-workflows whose going child runs are all waiting, and at least one is going.
     *
     * @param  Builder<NodeRun>  $steps
     */
    private function nestedWaiting(Builder $steps, int $depth): void
    {
        $steps->whereIn('type', self::NESTING)
            ->whereHas('childRuns', fn (Builder $children) => $this->constrain($children, $depth))
            ->whereDoesntHave('childRuns', fn (Builder $children) => $children->whereIn('status', RunStatus::inFlight())->whereNot(fn (Builder $waiting) => $this->constrain($waiting, $depth)));
    }

    /** Determine whether a loop or sub-workflow step has child runs and all that are going are waiting. */
    private function childrenWaiting(NodeRun $step, int $depth): bool
    {
        $going = $step->childRuns()->whereIn('status', RunStatus::inFlight())->get();

        return $going->isNotEmpty() && $going->every(fn (Run $child): bool => $this->isWaiting($child, $depth));
    }
}
