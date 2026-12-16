<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Data\Orb\NewTask;
use App\Enums\Orb\TaskOrigin;
use App\Enums\Orb\TaskPreset;
use App\Enums\Orb\TaskStatus;
use App\Enums\Orb\ThreadKind;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Billing\PlanLimitExceeded;
use App\Exceptions\Orb\OrbUnavailable;
use App\Exceptions\Orb\TaskChangeRefused;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Services\Orb\Tasks\TaskSchedules;
use Illuminate\Support\Facades\DB;

/** Make a task with its own chat and steps, and its schedule when it repeats; one Orb suggests waits for the member to accept it. */
final readonly class CreateTask
{
    public function __construct(private TaskSchedules $schedules) {}

    /**
     * Make it.
     *
     * @throws OrbUnavailable
     * @throws TaskChangeRefused
     * @throws PlanLimitExceeded
     */
    public function handle(NewTask $new): Task
    {
        if (! ($new->workspace->roleOf($new->user)?->has(Permission::AssistantUse) ?? false)) {
            throw new OrbUnavailable('You can\'t use Orb in this workspace.');
        }

        $title = $new->title ?? $new->preset?->title() ?? throw new TaskChangeRefused('A task needs a title.');
        $schedule = $new->schedule ?? ($new->event === null && $new->preset?->cron() !== null ? ['cron' => $new->preset->cron()] : null);

        if (in_array($new->preset, [TaskPreset::FollowUp, TaskPreset::Routine], true) && $new->event === null && blank($schedule['cron'] ?? null) && blank($schedule['run_once_at'] ?? null)) {
            throw new TaskChangeRefused("A {$new->preset->title()} task needs a time or a schedule.");
        }

        if ($new->preset === TaskPreset::MeetingPrep && Task::query()->where('workspace_id', $new->workspace->id)->where('user_id', $new->user->id)->where('preset', TaskPreset::MeetingPrep)->where('status', TaskStatus::Active)->exists()) {
            throw new TaskChangeRefused('You already have a Meeting prep task.');
        }

        return DB::transaction(function () use ($new, $title, $schedule): Task {
            $thread = Thread::query()->create(['workspace_id' => $new->workspace->id, 'user_id' => $new->user->id, 'kind' => ThreadKind::Task, 'title' => $title]);

            $task = Task::query()->create([
                'workspace_id' => $new->workspace->id,
                'user_id' => $new->user->id,
                'thread_id' => $thread->id,
                'title' => $title,
                'instructions' => $new->instructions ?? $new->preset?->instructions(),
                'status' => $new->origin === TaskOrigin::Suggestion ? TaskStatus::Suggested : TaskStatus::Active,
                'needs_input' => $new->needsInput,
                'origin' => $new->origin ?? ($schedule === null && $new->event === null && $new->preset !== TaskPreset::MeetingPrep ? TaskOrigin::Ask : TaskOrigin::Schedule),
                'preset' => $new->preset,
                'quiet' => $new->quiet ?? $new->preset?->quiet() ?? false,
                'options' => $new->options,
            ]);

            foreach ($new->steps as $position => $step) {
                $task->steps()->create(['position' => $position, 'title' => $step]);
            }

            if ($new->event === null) {
                $this->schedules->apply($task, $schedule);
            } else {
                $this->schedules->listen($task, $new->event);
            }

            return $task;
        });
    }
}
