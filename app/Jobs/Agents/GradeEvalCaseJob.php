<?php

declare(strict_types=1);

namespace App\Jobs\Agents;

use App\Models\Runtime\Turn;
use App\Services\Agents\Evaluations\EvalRuns;
use App\Services\Ai\Calls\FailureMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/** Grade an eval case once the agent's turn answering it finished; a rubric asks a judge model, so it runs off the request. */
#[Timeout(120)]
#[Tries(1)]
final class GradeEvalCaseJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $turnId)
    {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /** Grade it. */
    public function handle(EvalRuns $runs): void
    {
        $turn = Turn::query()->with('session')->find($this->turnId);

        if ($turn instanceof Turn) {
            $runs->gradeTurn($turn);
        }
    }

    /** Record an error for the case the job could not grade. */
    public function failed(?Throwable $exception): void
    {
        resolve(EvalRuns::class)->errorTurn($this->turnId, $exception instanceof Throwable ? FailureMessage::for($exception) : 'Grading stopped before it finished.');
    }
}
