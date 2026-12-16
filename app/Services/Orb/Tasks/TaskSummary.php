<?php

declare(strict_types=1);

namespace App\Services\Orb\Tasks;

use App\Models\Orb\Task;
use App\Models\Orb\TaskStep;

/** Describe tasks to Orb in plain lines: one per task for lists, and in full for the task a chat belongs to. */
final readonly class TaskSummary
{
    public function __construct(private TaskSchedules $schedules) {}

    /** Get one line for a task. */
    public function line(Task $task): string
    {
        $steps = $task->steps;
        $done = $steps->whereNotNull('done_at')->count();
        $schedule = $this->schedules->describe($task);
        $event = $this->schedules->describeEvent($task);
        $parts = array_filter([
            "[{$task->id}] {$task->title}",
            $task->status->value,
            $task->needs_input ? 'needs input' : null,
            $steps->isEmpty() ? null : "{$done}/{$steps->count()} steps",
            $event === null ? null : 'runs '.($event['webhook_url'] === null ? 'when something new arrives in an app' : "when its webhook is called: {$event['webhook_url']}"),
            $schedule === null ? null : 'repeats '.($schedule['cron'] ?? "once at {$schedule['run_once_at']}"),
        ]);

        return implode(' · ', $parts);
    }

    /** Get the full description of a task, with its steps. */
    public function full(Task $task): string
    {
        $steps = $task->steps->map(fn (TaskStep $step): string => ($step->done_at === null ? '- [ ] ' : '- [x] ')."{$step->title} [{$step->id}]")->implode("\n");

        return trim($this->line($task)."\n".($task->instructions ?? '')."\n".$steps);
    }
}
