<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Enums\Runs\NodeRunStatus;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Runs\TooManyRunningWorkflows;
use App\Exceptions\Workflows\RunNotContinuable;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Jobs\Workflows\ExecuteNodeJob;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Runs\WorkflowRunSlots;
use App\Services\Workflows\Engine\RunGraph;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Run a finished workflow run again as a new run, never changing the original's record.
 *
 * It pins to the original's version and keeps its trigger type, so it
 * reproduces the run that failed. From a step, the original's settled work
 * before that step is copied over instead of being paid for again.
 *
 * @phpstan-import-type Graph from Workflow
 */
final readonly class RetryWorkflowRun
{
    public function __construct(private CreditGate $creditGate, private WorkflowRunSlots $slots) {}

    /**
     * Retry it, from the start or from one step.
     *
     * @throws RunNotContinuable
     * @throws InsufficientCredits
     * @throws ValidationException when the step isn't in the run's graph
     * @throws TooManyRunningWorkflows
     */
    public function handle(Run $run, ?User $triggeredBy = null, ?string $fromNodeKey = null): Run
    {
        if (! $run->status->isTerminal()) {
            throw RunNotContinuable::stillRunning();
        }

        if (! $run->isWorkflowRun() || $run->workflow_version_id === null) {
            throw RunNotContinuable::notRetryable();
        }

        $graph = RunGraph::of($run);

        if ($fromNodeKey !== null && ! in_array($fromNodeKey, array_column($graph['nodes'], 'key'), true)) {
            throw ValidationException::withMessages(['from_node_key' => "This run has no step \"{$fromNodeKey}\"."]);
        }

        $this->creditGate->assertCanSpend($run->workspace);

        $retry = $this->slots->claim($run->workspace, fn (): Run => DB::transaction(function () use ($run, $graph, $fromNodeKey, $triggeredBy): Run {
            $retry = Run::query()->create([
                'workspace_id' => $run->workspace_id,
                'runnable_type' => $run->runnable_type,
                'runnable_id' => $run->runnable_id,
                'workflow_id' => $run->workflow_id,
                'workflow_version_id' => $run->workflow_version_id,
                'retried_from_run_id' => $run->id,
                'trigger_type' => $run->trigger_type,
                'entry_node_key' => $run->entry_node_key,
                'input' => $run->input ?? [],
                'triggered_by' => $triggeredBy?->id,
            ])->markRunning();

            if ($fromNodeKey !== null) {
                $this->carryOverUpstream($run, $retry, $graph, $fromNodeKey);
            }

            return $retry;
        }));

        if ($fromNodeKey === null) {
            dispatch(new DispatchNextNodesJob($retry->id));

            return $retry->refresh();
        }

        $resumed = $retry->nodeRuns()->create(['key' => $fromNodeKey, 'type' => RunGraph::node($graph, $fromNodeKey)['type'], 'input' => $retry->input]);
        dispatch(new ExecuteNodeJob($resumed->id));

        return $retry->refresh();
    }

    /**
     * Copy the original's settled steps that are neither the resume point nor after it, keeping their timings.
     *
     * @param  Graph  $graph
     */
    private function carryOverUpstream(Run $run, Run $retry, array $graph, string $fromNodeKey): void
    {
        $excluded = [$fromNodeKey => true];
        $queue = [$fromNodeKey];

        while ($queue !== []) {
            $key = array_shift($queue);

            foreach ($graph['edges'] as $edge) {
                if ($edge['from'] === $key && ! isset($excluded[$edge['to']])) {
                    $excluded[$edge['to']] = true;
                    $queue[] = $edge['to'];
                }
            }
        }

        $carried = $run->nodeRuns()->whereNotIn('key', array_keys($excluded))->whereIn('status', [NodeRunStatus::Completed, NodeRunStatus::Skipped, NodeRunStatus::Failed])->get();

        foreach ($carried as $nodeRun) {
            $retry->nodeRuns()->create($nodeRun->only(['key', 'type', 'input', 'status', 'output', 'usage', 'state', 'error', 'attempt', 'max_attempts', 'retry_delay_seconds', 'started_at', 'finished_at']));
        }
    }
}
