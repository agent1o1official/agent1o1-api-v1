<?php

declare(strict_types=1);

namespace App\Services\Orb\Meetings;

use App\Actions\Orb\CreateTask;
use App\Actions\Orb\RunTask;
use App\Data\Orb\Meeting;
use App\Data\Orb\NewTask;
use App\Enums\Orb\TaskPreset;
use App\Enums\Orb\TaskStatus;
use App\Enums\Workspaces\Permission;
use App\Models\Auth\User;
use App\Models\Orb\MeetingPrep;
use App\Models\Orb\OrbSettings;
use App\Models\Orb\Task;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Run a member's Meeting prep task shortly before each meeting, once per meeting.
 *
 * The calendar is read here rather than by Orb, so nothing is spent while no
 * meeting is near; Orb then writes the brief in the task's chat like any
 * scheduled task.
 */
final readonly class MeetingPreparer
{
    public function __construct(private UpcomingMeetings $meetings, private RunTask $run, private CreateTask $create) {}

    /** Prepare every meeting that is near, getting how many. */
    public function prepareDue(): int
    {
        $prepared = 0;

        foreach (Task::query()->with(['workspace', 'user', 'thread.runtimeSession'])->where('preset', TaskPreset::MeetingPrep)->where('status', TaskStatus::Active)->lazyById(100) as $task) {
            if (OrbSettings::schedulesPaused($task->workspace_id, $task->user_id) || ! ($task->workspace->roleOf($task->user)?->has(Permission::AssistantUse) ?? false)) {
                continue;
            }

            try {
                foreach ($this->meetings->until($task->workspace_id, $task->user, CarbonImmutable::now()->addMinutes($this->minutesBefore($task))) as $meeting) {
                    if ($meeting->external || ! $this->externalOnly($task)) {
                        $prepared += $this->prepare($task, $meeting) instanceof Run ? 1 : 0;
                    }
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $prepared;
    }

    /** Prepare one meeting, unless it already was. */
    public function prepare(Task $task, Meeting $meeting): ?Run
    {
        $prep = MeetingPrep::query()->firstOrCreate(['task_id' => $task->id, 'event_key' => $meeting->key()], ['title' => $meeting->title, 'starts_at' => $meeting->startsAt]);

        if (! $prep->wasRecentlyCreated) {
            return null;
        }

        $timezone = $task->workspace->timezone ?? 'UTC';
        $run = $this->run->handle($task, 'schedule', ['meeting' => $meeting->title, 'starts_at' => $meeting->startsAt->toIso8601String()], "Prepare me for this meeting.\n\n{$meeting->describe($timezone)}");
        $prep->update(['run_id' => $run->id]);

        return $run;
    }

    /** Get the member's Meeting prep task, made on first use. */
    public function taskFor(Workspace $workspace, User $user): Task
    {
        return Task::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->where('preset', TaskPreset::MeetingPrep)->where('status', TaskStatus::Active)->first()
            ?? $this->create->handle(new NewTask($user, $workspace, preset: TaskPreset::MeetingPrep));
    }

    /** Get how long before a meeting its prep starts. */
    private function minutesBefore(Task $task): int
    {
        return Cast::int($task->options['minutes_before'] ?? config('orb.meeting_prep_minutes'));
    }

    /** Determine whether only meetings with people from outside are prepared; they are unless switched off. */
    private function externalOnly(Task $task): bool
    {
        return ($task->options['external_only'] ?? true) !== false;
    }
}
