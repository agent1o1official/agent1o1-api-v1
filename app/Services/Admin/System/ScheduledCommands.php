<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use App\Models\Admin\ScheduledCommandRun;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Cron\CronExpression;
use DateTimeZone;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Str;

/** Record each scheduled command's runs, and list the schedule with when each last ran and how it went. */
final class ScheduledCommands
{
    /** @var array<string, string> */
    private array $running = [];

    /** Record a task starting. */
    public function starting(ScheduledTaskStarting $event): void
    {
        $run = ScheduledCommandRun::query()->create(['command' => $this->name($event->task), 'started_at' => now()]);
        $this->running[spl_object_hash($event->task)] = $run->id;
    }

    /** Record a task finishing. */
    public function finished(ScheduledTaskFinished $event): void
    {
        $this->close($event->task, $event->task->exitCode, null, (int) round($event->runtime * 1000));
    }

    /** Record a task failing. */
    public function failed(ScheduledTaskFailed $event): void
    {
        $this->close($event->task, 1, Str::limit($event->exception->getMessage(), 500, ''), null);
    }

    /**
     * List the schedule.
     *
     * @return list<array{command: string, expression: string, last_started_at: ?string, last_exit_code: ?int, last_duration_ms: ?int, last_error: ?string, failures_last_day: int, overdue: bool}>
     */
    public function overview(Schedule $schedule): array
    {
        $tasks = [];

        foreach ($schedule->events() as $task) {
            $name = $this->name($task);
            $last = ScheduledCommandRun::query()->where('command', $name)->latest('started_at')->first();
            $tasks[] = [
                'command' => $name,
                'expression' => $task->expression,
                'last_started_at' => $last?->started_at->toIso8601String(),
                'last_exit_code' => $last instanceof ScheduledCommandRun && $last->getAttribute('exit_code') !== null ? Cast::int($last->getAttribute('exit_code')) : null,
                'last_duration_ms' => $last instanceof ScheduledCommandRun && $last->getAttribute('duration_ms') !== null ? Cast::int($last->getAttribute('duration_ms')) : null,
                'last_error' => $last instanceof ScheduledCommandRun && $last->getAttribute('error') !== null ? Cast::string($last->getAttribute('error')) : null,
                'failures_last_day' => ScheduledCommandRun::query()->where('command', $name)->where('started_at', '>=', now()->subDay())->where('exit_code', '!=', 0)->count(),
                'overdue' => $this->isOverdue($task, $last),
            ];
        }

        return $tasks;
    }

    /**
     * List the commands that should have started by now but haven't.
     *
     * @return list<string>
     */
    public function overdue(Schedule $schedule): array
    {
        $late = [];

        foreach ($schedule->events() as $task) {
            $name = $this->name($task);

            if ($this->isOverdue($task, ScheduledCommandRun::query()->where('command', $name)->latest('started_at')->first())) {
                $late[] = $name;
            }
        }

        return $late;
    }

    /** Determine whether a task missed its last due time by more than the grace; one that never ran is late only once the schedule has run since it was due. */
    private function isOverdue(Event $task, ?ScheduledCommandRun $last): bool
    {
        $grace = config()->integer('super_admin_health.scheduler.overdue_grace_seconds');
        $timezone = $task->timezone instanceof DateTimeZone ? $task->timezone : new DateTimeZone(is_string($task->timezone) ? $task->timezone : config()->string('app.timezone'));
        $due = CarbonImmutable::instance(new CronExpression($task->expression)->getPreviousRunDate(now($timezone)->subSeconds($grace)->toDateTimeImmutable(), 0, true));

        if ($last instanceof ScheduledCommandRun) {
            return $last->started_at->lt($due->subSeconds(5));
        }

        return ScheduledCommandRun::query()->where('started_at', '>=', $due)->exists() && ScheduledCommandRun::query()->where('started_at', '<', $due)->exists();
    }

    /** Drop runs past their keep. */
    public function prune(): int
    {
        return Cast::int(ScheduledCommandRun::query()->where('started_at', '<', now()->subDays(config()->integer('super_admin_health.scheduler.keep_runs_days')))->delete());
    }

    /** Close the run row of a task. */
    private function close(Event $task, ?int $exitCode, ?string $error, ?int $durationMs): void
    {
        $id = $this->running[spl_object_hash($task)] ?? null;
        unset($this->running[spl_object_hash($task)]);

        if ($id !== null) {
            ScheduledCommandRun::query()->whereKey($id)->update(['finished_at' => now(), 'exit_code' => $exitCode, 'duration_ms' => $durationMs, 'error' => $error]);
        }
    }

    /** Get a task's name: its artisan command without the PHP binary, or its description. */
    private function name(Event $task): string
    {
        $command = (string) $task->command;

        if ($command !== '' && str_contains($command, 'artisan')) {
            return trim(Str::of(Str::after($command, 'artisan'))->replace(["'", '"'], '')->toString());
        }

        return $task->description ?? 'closure';
    }
}
