<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Actions\Workflows\StartWorkflowRun;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Runs\RunCanceller;

/** Run another workflow as a child run for a Sub-workflow step, and settle the step when the child finishes. */
final readonly class SubWorkflowCoordinator
{
    public function __construct(
        private StartWorkflowRun $start,
        private StepFailureHandler $failures,
        private RunCanceller $canceller,
    ) {}

    /**
     * Start the child run; a missing or unpublished workflow fails the step.
     *
     * @param  array<string, mixed>  $config
     */
    public function start(Run $run, NodeRun $nodeRun, array $config): void
    {
        $child = Workflow::query()->where('workspace_id', $run->workspace_id)->find(Cast::string($config['workflow_id'] ?? ''));

        if (! $child instanceof Workflow || ! $child->isPublished()) {
            $this->fail($run, $nodeRun, 'The referenced sub-workflow does not exist or is not published.');

            return;
        }

        $this->start->handle($child, Cast::array($config['input'] ?? []), parentNode: $nodeRun);

        if (! NodeRun::query()->whereKey($nodeRun->id)->where('status', NodeRunStatus::Running)->exists()) {
            $this->canceller->cancelChildRunsOf($nodeRun);
        }
    }

    /** Settle the step from its finished child: its output on success, its error otherwise. */
    public function resume(Run $child, NodeRun $nodeRun): void
    {
        if ($child->status === RunStatus::Completed) {
            if ($nodeRun->transitionFrom([NodeRunStatus::Running], ['status' => NodeRunStatus::Completed, 'output' => $child->output ?? [], 'finished_at' => now()])) {
                DispatchNextNodesJob::afterSettling($nodeRun->run_id, $nodeRun->id);
            }

            return;
        }

        $this->fail($nodeRun->run, $nodeRun, $child->error ?? 'Sub-workflow failed.');
    }

    /** Fail the step and route the failure. */
    private function fail(Run $run, NodeRun $nodeRun, string $message): void
    {
        if ($nodeRun->transitionFrom([NodeRunStatus::Running], ['status' => NodeRunStatus::Failed, 'error' => $message, 'finished_at' => now()])) {
            $this->failures->routeFailureOrFailRun($run, $nodeRun, RunGraph::of($run));
        }
    }
}
