<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Enums\Orb\ThreadKind;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runs\Run;
use App\Services\Integrations\Nodes\Cast;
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
        $prompt .= $this->sourceScope($task);
        $task->forceFill(['last_run_at' => now(), 'options' => $this->advancedCursors($task)])->save();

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

    /**
     * Tell the run which apps to read and, for each, since when; an app read for the first time is read in full.
     */
    private function sourceScope(Task $task): string
    {
        $sources = Cast::strings($task->options['sources'] ?? []);

        if ($sources === []) {
            return '';
        }

        $cursors = Cast::array($task->options['cursors'] ?? []);
        $lines = array_map(function (string $source) use ($cursors): string {
            $since = Cast::string($cursors[$source] ?? '');

            return "- {$source}".($since === '' ? '' : " (only what changed since {$since} UTC)");
        }, $sources);

        return "\n\nRead only these apps for this run, and leave the others alone:\n".implode("\n", $lines);
    }

    /**
     * Get the task's options with each chosen app's cursor moved to now, so the next run reads only what is new.
     *
     * @return ?array<string, mixed>
     */
    private function advancedCursors(Task $task): ?array
    {
        $sources = Cast::strings($task->options['sources'] ?? []);

        if ($sources === []) {
            return $task->options;
        }

        $cursors = array_intersect_key(Cast::array($task->options['cursors'] ?? []), array_flip($sources));

        foreach ($sources as $source) {
            $cursors[$source] = now()->utc()->toDateTimeString();
        }

        return [...$task->options ?? [], 'cursors' => $cursors];
    }
}
