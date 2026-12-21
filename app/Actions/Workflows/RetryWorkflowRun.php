<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Data\Workflows\StepOptions;
use App\Enums\Runs\NodeRunStatus;
use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Runs\TooManyRunningWorkflows;
use App\Exceptions\Workflows\RunNotContinuable;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Jobs\Workflows\ExecuteNodeJob;
use App\Models\Auth\User;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Runs\WorkflowRunSlots;
use App\Services\Workflows\Engine\RunGraph;
use App\Services\Workflows\Engine\WorkflowRunner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Run a finished workflow run again as a new run, never changing the original's record.
 *
 * It pins to the original's version and keeps its trigger type, so it
 * reproduces the run that failed. From a step, the original's settled work
 * before that step is copied over instead of being paid for again, and side
 * branches it never finished run again.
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

        if ($run->parent_run_id !== null && $run->loop_index !== null) {
            throw RunNotContinuable::loopItem();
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
                $retry->nodeRuns()->create(['key' => $fromNodeKey, 'type' => RunGraph::node($graph, $fromNodeKey)['type'], 'input' => $retry->input, ...$this->attempts($graph, $fromNodeKey)]);
            }

            return $retry;
        }));

        if ($fromNodeKey === null) {
            dispatch(new DispatchNextNodesJob($retry->id));

            return $retry->refresh();
        }

        $carried = $retry->nodeRuns()->where('pending_advance', true)->oldest()->oldest('id')->get();
        dispatch(new ExecuteNodeJob($retry->nodeRuns()->where('key', $fromNodeKey)->sole()->id));
        dispatch(new DispatchNextNodesJob($retry->id));

        foreach ($carried as $nodeRun) {
            $pending = dispatch(new DispatchNextNodesJob($retry->id, $nodeRun->id));
            $due = $this->delayedUntil($nodeRun);

            if ($due?->isFuture() === true) {
                $pending->delay($due);
            }
        }

        return $retry->refresh();
    }

    /** Get when a copied Delay step's wait ends, which is its original time and not a fresh wait. */
    private function delayedUntil(NodeRun $nodeRun): ?CarbonImmutable
    {
        if ($nodeRun->type !== WorkflowRunner::DELAY) {
            return null;
        }

        return $nodeRun->finished_at?->addSeconds(Cast::int($nodeRun->output['seconds'] ?? 0));
    }

    /**
     * Copy the original's settled steps that are neither the resume point nor after it, keeping their timings.
     *
     * Each is gone over again, so what it led to that was cancelled is made again. A failure on a side branch that ended
     * the original isn't copied, so it runs again; one leading to the resume point is, as the person chose to go on past it.
     *
     * @param  Graph  $graph
     */
    private function carryOverUpstream(Run $run, Run $retry, array $graph, string $fromNodeKey): void
    {
        $excluded = $this->reach($graph, $fromNodeKey, 'from', 'to');
        $upstream = $this->reach($graph, $fromNodeKey, 'to', 'from');

        $carried = $run->nodeRuns()->whereNotIn('key', array_keys($excluded))->whereIn('status', [NodeRunStatus::Completed, NodeRunStatus::Skipped, NodeRunStatus::Failed])->get();

        foreach ($carried as $nodeRun) {
            if ($nodeRun->status === NodeRunStatus::Failed && ! isset($upstream[$nodeRun->key]) && ! RunGraph::handlesError($graph, $nodeRun->key) && ! RunGraph::carriesOn($graph, $nodeRun->key)) {
                continue;
            }

            $retry->nodeRuns()->create(['pending_advance' => $nodeRun->status !== NodeRunStatus::Skipped, 'carried_over' => true, ...$nodeRun->only(['key', 'type', 'input', 'status', 'output', 'usage', 'state', 'error', 'attempt', 'max_attempts', 'retry_delay_seconds', 'started_at', 'finished_at'])]);
        }
    }

    /**
     * Get a step and every step reached from it, following connections one way.
     *
     * @param  Graph  $graph
     * @param  'from'|'to'  $at
     * @param  'from'|'to'  $next
     *
     * @return array<string, true>
     */
    private function reach(array $graph, string $key, string $at, string $next): array
    {
        $reached = [$key => true];
        $queue = [$key];

        while ($queue !== []) {
            $current = array_shift($queue);

            foreach ($graph['edges'] as $edge) {
                if ($edge[$at] === $current && ! isset($reached[$edge[$next]])) {
                    $reached[$edge[$next]] = true;
                    $queue[] = $edge[$next];
                }
            }
        }

        return $reached;
    }

    /**
     * Get a step's retry settings, as a run keeps them on the step.
     *
     * @param  Graph  $graph
     *
     * @return array{max_attempts: int, retry_delay_seconds: int}
     */
    private function attempts(array $graph, string $key): array
    {
        $options = StepOptions::fromNodeConfig(RunGraph::node($graph, $key)['config']);

        return ['max_attempts' => $options->maxAttempts, 'retry_delay_seconds' => $options->retryDelaySeconds];
    }
}
