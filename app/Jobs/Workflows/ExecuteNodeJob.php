<?php

declare(strict_types=1);

namespace App\Jobs\Workflows;

use App\Models\Runs\NodeRun;
use App\Services\Ai\Calls\AiCallContext;
use App\Services\Workflows\Engine\LostJobRecovery;
use App\Services\Workflows\Engine\WorkflowRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/** Run exactly one workflow step, with its AI calls tied to the run and the step. */
#[Timeout(120)]
#[Tries(1)]
final class ExecuteNodeJob implements ShouldQueue
{
    use Queueable;

    /** Whether this copy was queued after the first was lost. */
    public bool $afterLoss = false;

    /**
     * Create a new job instance on the workflow steps' own queue.
     */
    public function __construct(
        public string $nodeRunId,
        public bool $pastBreakpoint = false,
    ) {
        $this->onConnection(config()->string('queue.workflows_connection'));
        $this->onQueue('workflows-execute');
    }

    /** Run the step. */
    public function handle(WorkflowRunner $runner, AiCallContext $calls): void
    {
        $nodeRun = NodeRun::query()->find($this->nodeRunId);

        if ($nodeRun === null) {
            return;
        }

        $calls->run([
            'workspace_id' => $nodeRun->run->workspace_id,
            'user_id' => $nodeRun->run->triggered_by,
            'feature' => 'workflow_step',
            'run_id' => $nodeRun->run_id,
        ], fn () => $runner->executeStep($nodeRun, $this->pastBreakpoint));
    }

    /** Recover the step when the job stopped without finishing. */
    public function failed(?Throwable $exception): void
    {
        resolve(LostJobRecovery::class)->afterLostStep($this->nodeRunId, $this->afterLoss, $this->pastBreakpoint);
    }
}
