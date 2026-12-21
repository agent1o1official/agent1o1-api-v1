<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Enums\Orb\TaskPreset;
use App\Enums\Orb\ThreadKind;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runs\Run;
use App\Services\Ai\Calls\FailureMessage;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Tasks\TaskSchedules;
use App\Services\Orb\Threads;
use App\Services\Runtime\Loop\TurnLoop;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Run a task now, on a schedule or by hand: a run is recorded and Orb works on it in the task's own chat; the run settles when Orb's turn finishes.
 */
final readonly class RunTask
{
    public function __construct(
        private TurnLoop $loop,
        private Threads $threads,
        private RewindTaskCheckpoint $rewind,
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

        $startedAt = now();

        $run = Run::query()->create([
            'workspace_id' => $task->workspace_id,
            'runnable_type' => TaskSchedules::TARGET,
            'runnable_id' => $task->id,
            'status' => RunStatus::Running,
            'trigger_type' => $triggerType,
            'input' => $payload === [] ? null : $payload,
            'triggered_by' => $task->user_id,
            'started_at' => $startedAt,
        ]);
        $prompt .= $this->sourceScope($task);
        $task->forceFill(['last_run_at' => $startedAt, 'options' => $this->advancedCursors($task, $startedAt)])->save();

        try {
            $this->loop->send($this->threads->session($thread), $prompt, $run->id);
        } catch (Throwable $e) {
            $run->update(['status' => RunStatus::Failed, 'error' => FailureMessage::for($e), 'finished_at' => now()]);
            $this->rewind->handle($run);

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
     *
     * A brief or check-in that names no apps reads them all, from its last run on.
     */
    private function sourceScope(Task $task): string
    {
        $sources = Cast::strings($task->options['sources'] ?? []);

        if ($sources === []) {
            return in_array($task->preset, [TaskPreset::Brief, TaskPreset::CheckIn], true) && $task->last_run_at !== null
                ? "\n\nThis last ran at {$task->last_run_at->utc()->toDateTimeString()} UTC: report only what changed in my apps and messages since then, and leave out what you reported then."
                : '';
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
    private function advancedCursors(Task $task, CarbonInterface $at): ?array
    {
        $sources = Cast::strings($task->options['sources'] ?? []);

        if ($sources === []) {
            return $task->options;
        }

        $cursors = array_intersect_key(Cast::array($task->options['cursors'] ?? []), array_flip($sources));

        foreach ($sources as $source) {
            $cursors[$source] = $at->utc()->toDateTimeString();
        }

        return [...$task->options ?? [], 'cursors' => $cursors];
    }
}
