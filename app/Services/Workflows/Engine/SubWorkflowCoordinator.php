<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Actions\Workflows\StartWorkflowRun;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Workflows\WorkflowJobLost;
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
        private Nesting $nesting,
    ) {}

    /**
     * Start the child run; a missing or unpublished workflow, or one already running this step, fails it.
     *
     * @param  array<string, mixed>  $config
     */
    public function start(Run $run, NodeRun $nodeRun, array $config): void
    {
        $child = Workflow::query()->where('workspace_id', $run->workspace_id)->find(Cast::string($config['workflow_id'] ?? ''));
        $problem = ! $child instanceof Workflow || ! $child->isPublished() ? 'The referenced sub-workflow does not exist or is not published.' : $this->nesting->problem($run, $child);

        if ($problem !== null || ! $child instanceof Workflow) {
            $this->failures->fail($run, $nodeRun, RunGraph::of($run), $problem, mayRetry: false);

            return;
        }

        // The child keeps how the parent started, so pinned data never stands in during a live run.
        $this->start->handle($child, Cast::array($config['input'] ?? []), triggerType: $run->trigger_type, parentNode: $nodeRun);

        if (! NodeRun::query()->whereKey($nodeRun->id)->where('status', NodeRunStatus::Running)->exists()) {
            $this->canceller->cancelChildRunsOf($nodeRun);
        }
    }

    /** Settle the step from its finished child: its output on success, its error otherwise. */
    public function resume(Run $child, NodeRun $nodeRun): void
    {
        if ($child->status !== RunStatus::Completed) {
            $this->failures->fail($nodeRun->run, $nodeRun, RunGraph::of($nodeRun->run), $child->error ?? 'Sub-workflow failed.');

            return;
        }

        if ($nodeRun->transitionFrom([NodeRunStatus::Running], ['status' => NodeRunStatus::Completed, 'output' => $child->output ?? [], 'finished_at' => now()])) {
            DispatchNextNodesJob::afterSettling($nodeRun->run_id, $nodeRun->id);
        }
    }

    /** Carry a step on whose child finished, or was never started, while the job to tell it was lost. */
    public function recover(NodeRun $nodeRun): void
    {
        $child = $nodeRun->childRuns()->where('created_at', '>=', $nodeRun->started_at)->latest()->latest('id')->first();

        if (! $child instanceof Run) {
            $this->failures->fail($nodeRun->run, $nodeRun, RunGraph::of($nodeRun->run), WorkflowJobLost::step()->getMessage());
        } elseif ($child->status->isTerminal()) {
            $this->resume($child, $nodeRun);
        }
    }
}
