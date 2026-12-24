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
     * @param  Graph  $graph
     * @param  list<string>  $secretValues
     */
    public function handle(Run $run, NodeRun $nodeRun, array $graph, Throwable $e, array $secretValues = []): void
    {
        $this->fail($run, $nodeRun, $graph, $this->secrets->redact(ProviderErrorMessage::for($e), $secretValues), mayRetry: ! $e instanceof InvalidNodeInput && ! $e instanceof RunBudgetExceeded);
    }

    /**
     * Retry a step that went wrong while it has attempts left, or fail it and route the failure; one already moved on is left alone.
     *
     * @param  Graph  $graph
     * @param  array<string, mixed>  $attributes  what a failed step also keeps
     */
    public function fail(Run $run, NodeRun $nodeRun, array $graph, string $message, NodeRunStatus $from = NodeRunStatus::Running, bool $mayRetry = true, array $attributes = []): void
    {
        $options = StepOptions::fromNodeConfig(RunGraph::node($graph, $nodeRun->key)['config']);

        if ($mayRetry && $nodeRun->attempt < $options->maxAttempts) {
            $this->retry($nodeRun, $options, $message, $from);

            return;
        }

        if ($nodeRun->transitionFrom([$from], [...$attributes, 'status' => NodeRunStatus::Failed, 'error' => $message, 'finished_at' => now(), 'callback_token' => null])) {
            $this->routeFailureOrFailRun($run, $nodeRun, $graph);
        }
    }

    /**
     * Follow a failed step's error connection, or carry on past it when set to, or fail the run.
     *
     * @param  Graph  $graph
     */
    public function routeFailureOrFailRun(Run $run, NodeRun $nodeRun, array $graph): void
    {
        if (RunGraph::handlesError($graph, $nodeRun->key) || RunGraph::carriesOn($graph, $nodeRun->key)) {
            DispatchNextNodesJob::afterSettling($run->id, $nodeRun->id);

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

    /** Get the longest a step's next attempt may wait in the queue, in seconds. */
    public static function longestWait(NodeRun $nodeRun): int
    {
        return $nodeRun->attempt < 2 ? 0 : (int) ceil(self::backoff($nodeRun->attempt - 1, $nodeRun->retry_delay_seconds) * 1.25);
    }

    /** Put the step back to pending and run it again after an exponential, jittered wait. */
    private function retry(NodeRun $nodeRun, StepOptions $options, string $message, NodeRunStatus $from): void
    {
        $backoff = self::backoff($nodeRun->attempt, $options->retryDelaySeconds);
        $delay = max(0, (int) round($backoff + $backoff * random_int(-25, 25) / 100));

        if ($nodeRun->transitionFrom([$from], ['status' => NodeRunStatus::Pending, 'attempt' => $nodeRun->attempt + 1, 'error' => $message, 'output' => null, 'callback_token' => null, 'callback_expires_at' => null])) {
            dispatch(new ExecuteNodeJob($nodeRun->id))->delay(now()->addSeconds($delay));
        }
    }

    /** Get the seconds to wait after an attempt, before any jitter. */
    private static function backoff(int $attempt, int $delaySeconds): int
    {
        return (int) min(max($delaySeconds, 1) * (2 ** ($attempt - 1)), 3600);
    }
}
