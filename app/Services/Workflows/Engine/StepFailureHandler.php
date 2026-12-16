<?php

declare(strict_types=1);

namespace App\Services\Workflows\Engine;

use App\Data\Workflows\StepOptions;
use App\Enums\Runs\NodeRunStatus;
use App\Enums\Runs\RunStatus;
use App\Events\Runs\RunFailed;
use App\Events\Runs\RunStateChanged;
use App\Exceptions\Runs\RunBudgetExceeded;
use App\Exceptions\Workflows\InvalidNodeInput;
use App\Jobs\Workflows\DispatchNextNodesJob;
use App\Jobs\Workflows\ExecuteNodeJob;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowEdge;
use App\Services\Ai\Calls\ProviderErrorMessage;
use App\Services\Integrations\Secrets\PlatformSecrets;
use App\Services\Runs\RunCanceller;
use Throwable;

/**
 * Decide what a failed step does: retry with backoff, follow its error connection, carry on, or fail the run.
 *
 * The error it keeps is the one a member can act on, scrubbed of the step's secrets, the platform's credentials and anything key-shaped.
 *
 * @phpstan-import-type Graph from Workflow
 * @phpstan-import-type GraphNode from Workflow
 */
final readonly class StepFailureHandler
{
    public function __construct(
        private PlatformSecrets $secrets,
        private RunCanceller $canceller,
    ) {}

    /**
     * Handle a step that threw; bad input and the run's credit cap are never retried.
     *
     * @param  GraphNode  $node
     * @param  Graph  $graph
     * @param  list<string>  $secretValues
     */
    public function handle(Run $run, NodeRun $nodeRun, array $node, array $graph, Throwable $e, array $secretValues = []): void
    {
        $options = StepOptions::fromNodeConfig($node['config']);
        $message = $this->secrets->redact(ProviderErrorMessage::for($e), $secretValues);

        if ($nodeRun->attempt < $options->maxAttempts && ! $e instanceof InvalidNodeInput && ! $e instanceof RunBudgetExceeded) {
            $this->retry($nodeRun, $options, $message);

            return;
        }

        if (! $nodeRun->transitionFrom([NodeRunStatus::Running], ['status' => NodeRunStatus::Failed, 'error' => $message, 'finished_at' => now()])) {
            return;
        }

        $this->routeFailureOrFailRun($run, $nodeRun, $graph, $options->continueOnError);
    }

    /**
     * Follow a failed step's error connection, or carry on past it when set to, or fail the run.
     *
     * @param  Graph  $graph
     */
    public function routeFailureOrFailRun(Run $run, NodeRun $nodeRun, array $graph, bool $continueOnError = false): void
    {
        $hasErrorEdge = array_any($graph['edges'], fn (array $edge): bool => $edge['from'] === $nodeRun->key && $edge['condition'] === WorkflowEdge::ERROR_CONDITION);

        if ($hasErrorEdge || $continueOnError) {
            DispatchNextNodesJob::afterSettling($run->id, $nodeRun->id, $continueOnError && ! $hasErrorEdge);

            return;
        }

        $this->failRun($run, $nodeRun->error ?? 'A step failed.');
    }

    /** Fail the run, settling its in-flight steps and stopping its children, as a cancel would; a run already over keeps its outcome. */
    public function failRun(Run $run, string $message): void
    {
        $run->refresh();

        if ($run->status->isTerminal()) {
            return;
        }

        $this->canceller->settleInFlightNodeRuns($run);

        $failed = Run::query()->whereKey($run->id)->whereIn('status', RunStatus::inFlight())->update(['status' => RunStatus::Failed, 'error' => $message, 'finished_at' => now(), 'updated_at' => now()]);

        if ($failed === 0) {
            return;
        }

        $run->refresh();
        event(new RunStateChanged($run));

        foreach ($run->nodeRuns()->get() as $nodeRun) {
            $this->canceller->cancelChildRunsOf($nodeRun);
        }

        event(new RunFailed($run));
    }

    /** Put the step back to pending and run it again after an exponential, jittered wait. */
    private function retry(NodeRun $nodeRun, StepOptions $options, string $message): void
    {
        $base = max($options->retryDelaySeconds, 1);
        $exponential = min($base * (2 ** ($nodeRun->attempt - 1)), 3600);
        $delay = max(0, (int) round($exponential + $exponential * random_int(-25, 25) / 100));

        if ($nodeRun->transitionFrom([NodeRunStatus::Running], ['status' => NodeRunStatus::Pending, 'attempt' => $nodeRun->attempt + 1, 'error' => $message])) {
            dispatch(new ExecuteNodeJob($nodeRun->id))->delay(now()->addSeconds($delay));
        }
    }
}
