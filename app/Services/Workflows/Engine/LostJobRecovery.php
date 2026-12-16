<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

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
    public function __construct(
        private StepFailureHandler $failures,
        private LoopCoordinator $loops,
        private SubWorkflowCoordinator $subWorkflows,
    ) {}

    /** Carry a step on from wherever its lost job stopped; one lost twice before it began fails. */
    public function afterLostStep(string $nodeRunId, bool $lostBefore = false, bool $pastBreakpoint = false): void
    {
        $nodeRun = NodeRun::query()->find($nodeRunId);

        if ($nodeRun === null || $nodeRun->run->status->isTerminal()) {
            return;
        }

        match ($nodeRun->status) {
            NodeRunStatus::Pending => $this->startAgain($nodeRun, $lostBefore, $pastBreakpoint),
            NodeRunStatus::Running => $this->interrupted($nodeRun),
            NodeRunStatus::Completed => DispatchNextNodesJob::afterSettling($nodeRun->run_id, $nodeRun->id),
            NodeRunStatus::Failed => $this->failures->routeFailureOrFailRun($nodeRun->run, $nodeRun, RunGraph::of($nodeRun->run)),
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
            $again = new DispatchNextNodesJob($job->runId, $job->settledNodeRunId);
            $again->afterLoss = true;
            dispatch($again);

            return;
        }

        $this->failures->failRun($run, WorkflowJobLost::run()->getMessage());
    }

    /** Settle a step stopped mid-way: from the runs it started, or through the usual policy. */
    public function interrupted(NodeRun $nodeRun): void
    {
        match ($nodeRun->type) {
            'loop' => $this->loops->recover($nodeRun),
            'subflow' => $this->subWorkflows->recover($nodeRun),
            default => $this->failures->handle($nodeRun->run, $nodeRun, RunGraph::of($nodeRun->run), WorkflowJobLost::step()),
        };
    }

    /** Queue a step that never began once more, or fail it. */
    private function startAgain(NodeRun $nodeRun, bool $lostBefore, bool $pastBreakpoint): void
    {
        if ($lostBefore) {
            if ($nodeRun->transitionFrom([NodeRunStatus::Pending], ['status' => NodeRunStatus::Running, 'started_at' => now()])) {
                $this->failures->handle($nodeRun->run, $nodeRun, RunGraph::of($nodeRun->run), WorkflowJobLost::step());
            }

            return;
        }

        $again = new ExecuteNodeJob($nodeRun->id, $pastBreakpoint);
        $again->afterLoss = true;
        dispatch($again);
    }
}
