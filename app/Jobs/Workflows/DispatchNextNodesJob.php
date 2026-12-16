<?php

declare(strict_types=1);

namespace App\Jobs\Workflows;

use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Services\Workflows\Engine\GraphAdvancer;
use App\Services\Workflows\Engine\LostJobRecovery;
use App\Services\Workflows\Engine\RunGraph;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/** Decide what runs next in a workflow run: its entry steps, or what a settled step leads to. */
#[Tries(1)]
final class DispatchNextNodesJob implements ShouldQueue
{
    use Queueable;

    /** Whether this copy was queued after the first was lost. */
    public bool $afterLoss = false;

    /**
     * Create a new job instance on the queue that moves runs on.
     */
    public function __construct(
        public string $runId,
        public ?string $settledNodeRunId = null,
        public bool $continueOnError = false,
    ) {
        $this->onConnection(config()->string('queue.workflows_connection'));
        $this->onQueue('workflows-dispatch');
    }

    /** Queue the moving-on after a step settled, marking the step as still owing its successors so the run can't finish in between. */
    public static function afterSettling(string $runId, string $settledNodeRunId, bool $continueOnError = false): PendingDispatch
    {
        NodeRun::query()->whereKey($settledNodeRunId)->update(['pending_advance' => true]);

        return dispatch(new self($runId, $settledNodeRunId, $continueOnError));
    }

    /** Move the run on. */
    public function handle(GraphAdvancer $advancer): void
    {
        $run = Run::query()->find($this->runId);

        if ($run === null) {
            return;
        }

        $graph = RunGraph::of($run);

        if ($this->settledNodeRunId === null) {
            $advancer->startEntries($run, $graph);

            return;
        }

        $settled = NodeRun::query()->find($this->settledNodeRunId);

        if ($settled instanceof NodeRun) {
            $advancer->advance($run, $settled, $graph, $this->continueOnError);
        }
    }

    /** Recover the run when the job stopped without finishing. */
    public function failed(?Throwable $exception): void
    {
        resolve(LostJobRecovery::class)->afterLostAdvance($this);
    }
}
