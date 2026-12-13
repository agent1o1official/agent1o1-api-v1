<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Enums\Orb\ThreadKind;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runs\Run;
use App\Services\Orb\Tasks\TaskSchedules;
use App\Services\Orb\Threads;
use App\Services\Runtime\Loop\TurnLoop;
use Throwable;

/**
 * Run a task now, on a schedule or by hand: a run is recorded and Orb works on it in the task's own chat; the run settles when Orb's turn finishes.
 */
final readonly class RunTask
{
    public function __construct(
        private TurnLoop $loop,
        private Threads $threads,
    ) {}

    /**
     * Start the run.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws InsufficientCredits
     */
    public function handle(Task $task, string $triggerType, array $payload, string $prompt): Run
    {
        $thread = $task->thread ?? $this->threadFor($task);

        $run = Run::query()->create([
            'workspace_id' => $task->workspace_id,
            'runnable_type' => TaskSchedules::TARGET,
            'runnable_id' => $task->id,
            'status' => RunStatus::Running,
            'trigger_type' => $triggerType,
            'input' => $payload === [] ? null : $payload,
            'triggered_by' => $task->user_id,
            'started_at' => now(),
        ]);
        $task->forceFill(['last_run_at' => now()])->save();

        try {
            $this->loop->send($this->threads->session($thread), $prompt, $run->id);
        } catch (Throwable $e) {
            $run->update(['status' => RunStatus::Failed, 'error' => $e->getMessage(), 'finished_at' => now()]);

            throw $e;
        }

        return $run->refresh();
    }

    /** Give a task that lost its chat a new one. */
    private function threadFor(Task $task): Thread
    {
        $thread = Thread::query()->create(['workspace_id' => $task->workspace_id, 'user_id' => $task->user_id, 'kind' => ThreadKind::Task, 'title' => $task->title]);
        $task->forceFill(['thread_id' => $thread->id])->save();

        return $thread;
    }
}
