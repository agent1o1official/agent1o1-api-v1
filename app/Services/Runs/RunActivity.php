<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tell the workflow runs that are working from those that only wait.
 *
 * A run waits when all it has left is a person, a callback, an agent or a Delay step's time, in itself or in the runs its
 * loops and sub-workflows started. Anything else, such as a step queued or between steps, is work.
 */
final readonly class RunActivity
{
    private const int CHUNK = 200;

    /** The step types that stay running while the runs they started go on. */
    private const array STARTS_RUNS = ['loop', 'subflow'];

    private const string DELAY = 'delay';

    /**
     * Count the workspace's top-level workflow runs that are working, looking no further than a given number.
     */
    public function working(Workspace $workspace, int $upTo): int
    {
        $working = 0;

        Run::query()
            ->where('workspace_id', $workspace->id)
            ->where('runnable_type', Run::WORKFLOW_RUNNABLE)
            ->whereNull('parent_run_id')
            ->whereIn('status', [RunStatus::Pending, RunStatus::Running])
            ->select('id')
            ->chunkById(self::CHUNK, function (Collection $runs) use (&$working, $upTo): bool {
                $working += $this->countWorking(array_values(array_map(Cast::string(...), $runs->modelKeys())));

                return $working < $upTo;
            });

        return $working;
    }

    /**
     * Count the working runs among the given ones, going down a level of child runs at a time.
     *
     * @param  list<string>  $runIds
     */
    private function countWorking(array $runIds): int
    {
        $working = [];
        $level = array_combine($runIds, $runIds);

        while ($level !== []) {
            $steps = $this->openSteps(array_keys($level));
            $parents = [];

            foreach ($level as $runId => $topId) {
                $open = $steps->where('run_id', $runId);

                if ($open->isEmpty() || $open->contains(fn (NodeRun $step): bool => ! $this->startsRuns($step) && ! $this->waits($step))) {
                    $working[$topId] = true;

                    continue;
                }

                foreach ($open->filter($this->startsRuns(...)) as $step) {
                    $parents[$step->id] = $topId;
                }
            }

            $parents = array_filter($parents, fn (string $topId): bool => ! isset($working[$topId]));
            $level = [];
            $childless = $parents;

            foreach ($this->childrenOf(array_keys($parents)) as $child) {
                $level[$child->id] = $parents[(string) $child->parent_node_id];
                unset($childless[(string) $child->parent_node_id]);
            }

            $working += array_fill_keys($childless, true);
            $level = array_filter($level, fn (string $topId): bool => ! isset($working[$topId]));
        }

        return count($working);
    }

    /**
     * Get the runs' steps that aren't over, or are over but haven't moved the run on yet.
     *
     * @param  list<string>  $runIds
     *
     * @return Collection<int, NodeRun>
     */
    private function openSteps(array $runIds): Collection
    {
        return NodeRun::query()
            ->whereIn('run_id', $runIds)
            ->where(fn (Builder $query): Builder => $query->whereIn('status', NodeRunStatus::inFlight())->orWhere('pending_advance', true))
            ->get(['id', 'run_id', 'type', 'status', 'output', 'pending_advance', 'finished_at']);
    }

    /**
     * Get the unfinished runs the steps started.
     *
     * @param  list<string>  $stepIds
     *
     * @return Collection<int, Run>
     */
    private function childrenOf(array $stepIds): Collection
    {
        return $stepIds === [] ? new Collection : Run::query()->whereIn('parent_node_id', $stepIds)->whereIn('status', RunStatus::inFlight())->get(['id', 'parent_node_id']);
    }

    /** Determine whether the step is running through the runs it started. */
    private function startsRuns(NodeRun $step): bool
    {
        return $step->status === NodeRunStatus::Running && in_array($step->type, self::STARTS_RUNS, true);
    }

    /** Determine whether the step waits without working: on a person, a callback or an agent, at a breakpoint, or for a delay to pass. */
    private function waits(NodeRun $step): bool
    {
        if ($step->type === self::DELAY && $step->status === NodeRunStatus::Completed) {
            return $step->finished_at?->addSeconds(Cast::int($step->output['seconds'] ?? 0))->isFuture() ?? false;
        }

        return in_array($step->status, [NodeRunStatus::AwaitingApproval, NodeRunStatus::AwaitingCallback, NodeRunStatus::Paused], true);
    }
}
