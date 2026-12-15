<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Enums\Orb\TaskStatus;
use App\Exceptions\Orb\TaskChangeRefused;
use App\Models\Orb\Task;
use App\Services\Orb\Tasks\TaskSchedules;
use Illuminate\Support\Facades\DB;

/**
 * Change a task: its title, instructions, list, whether it needs the member, and its schedule.
 *
 * Orb may close a one-off task once its work is done, which the member can undo; only the member ends one that repeats.
 */
final readonly class UpdateTask
{
    public function __construct(private TaskSchedules $schedules) {}

    /**
     * Apply the changes given; a schedule key that is present sets or clears the schedule.
     *
     * @param  array{title?: string, instructions?: ?string, status?: TaskStatus, needs_input?: bool, quiet?: bool, schedule?: ?array{cron?: ?string, run_once_at?: ?string, timezone?: ?string}}  $changes
     *
     * @throws TaskChangeRefused
     */
    public function handle(Task $task, array $changes, bool $byMember): Task
    {
        $status = $changes['status'] ?? null;

        if ($status === TaskStatus::Done && ! $byMember && ($task->trigger->is_active ?? false) && filled($task->trigger->config['cron'] ?? null)) {
            throw new TaskChangeRefused('This task repeats, so only the member can mark it done.');
        }

        return DB::transaction(function () use ($task, $changes, $status): Task {
            $task->fill(array_intersect_key($changes, array_flip(['title', 'instructions', 'needs_input', 'quiet', 'options'])));

            if ($status instanceof TaskStatus && $status !== $task->status) {
                $task->status = $status;
                $task->completed_at = $status === TaskStatus::Done ? now() : null;
                $task->needs_input = $task->needs_input && $status === TaskStatus::Active;
            }

            $task->save();

            if ($task->wasChanged('title')) {
                $task->thread?->update(['title' => $task->title]);
            }

            if (array_key_exists('schedule', $changes)) {
                $this->schedules->apply($task, $changes['schedule']);
            } else {
                $this->schedules->sync($task);
            }

            return $task;
        });
    }
}
