<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Data\Workflows\StepOptions;
use App\Enums\Runs\NodeRunStatus;
use App\Exceptions\Workflows\WorkflowJobLost;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Jobs\Workflows\ExecuteNodeJob;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;

/**
 * Settle what a lost workflow job left behind, so a run whose worker died never stays running forever.
 *
 * Every action is safe to repeat: a step is claimed by one worker only, and
 * steps are unique per run and key.
 */
final readonly class LostJobRecovery
{
    public function __construct(private StepFailureHandler $failures) {}

    /** Carry a step on from wherever its lost job stopped. */
    public function afterLostStep(string $nodeRunId): void
    {
        $nodeRun = NodeRun::query()->find($nodeRunId);

        if ($nodeRun === null || $nodeRun->run->status->isTerminal()) {
            return;
        }

        $run = $nodeRun->run;
        $graph = RunGraph::of($run);
        $node = RunGraph::node($graph, $nodeRun->key, $nodeRun->type);

        match ($nodeRun->status) {
            NodeRunStatus::Pending => dispatch(new ExecuteNodeJob($nodeRun->id)),
            NodeRunStatus::Running => $this->failInterrupted($run, $nodeRun, $node, $graph),
            NodeRunStatus::Completed => DispatchNextNodesJob::afterSettling($run->id, $nodeRun->id),
            NodeRunStatus::Failed => $this->failures->routeFailureOrFailRun($run, $nodeRun, $graph, StepOptions::fromNodeConfig($node['config'])->continueOnError),
            default => null,
        };
    }

    /** Queue a lost moving-on job once more; if that copy is lost too, fail the run. */
    public function afterLostAdvance(DispatchNextNodesJob $job): void
    {
        $run = Run::query()->find($job->runId);

        if ($run === null || $run->status->isTerminal()) {
            return;
        }

        if (! $job->afterLoss) {
            $again = new DispatchNextNodesJob($job->runId, $job->settledNodeRunId, $job->continueOnError);
            $again->afterLoss = true;
            dispatch($again);

            return;
        }

        $this->failures->failRun($run, WorkflowJobLost::run()->getMessage());
    }

    /**
     * Fail a step stopped mid-way through the usual policy, leaving one whose child runs started, since they resume it.
     *
     * @param  array{key: string, type: string, config: array<string, mixed>}  $node
     * @param  array{nodes: list<array{key: string, type: string, config: array<string, mixed>}>, edges: list<array{from: string, to: string, condition: ?string}>}  $graph
     */
    private function failInterrupted(Run $run, NodeRun $nodeRun, array $node, array $graph): void
    {
        if (Run::query()->where('parent_node_id', $nodeRun->id)->exists()) {
            return;
        }

        $this->failures->handle($run, $nodeRun, $node, $graph, WorkflowJobLost::step());
    }
}
