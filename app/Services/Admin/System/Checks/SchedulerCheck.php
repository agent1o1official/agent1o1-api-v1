<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use App\Models\Admin\ScheduledCommandRun;
use App\Services\Admin\System\ScheduledCommands;
use Illuminate\Console\Scheduling\Schedule;

/** Check the scheduler is running, from the last scheduled command it started, and that no command missed its time. */
final readonly class SchedulerCheck implements HealthCheck
{
    /**
     * Create a new check instance.
     */
    public function __construct(private Schedule $schedule, private ScheduledCommands $commands) {}

    /** Get the check's name. */
    public function name(): string
    {
        return 'scheduler';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        $last = ScheduledCommandRun::query()->latest('started_at')->first();

        if (! $last instanceof ScheduledCommandRun) {
            return ['status' => self::DEGRADED, 'message' => 'No scheduled command has run yet.'];
        }

        $age = (int) $last->started_at->diffInSeconds(now(), true);

        if ($age > config()->integer('super_admin_health.scheduler.stale_seconds')) {
            return ['status' => self::DOWN, 'message' => "Nothing scheduled has started for {$age} seconds; the scheduler looks stopped.", 'details' => ['last_started_at' => $last->started_at->toIso8601String()]];
        }

        $overdue = $this->commands->overdue($this->schedule);

        return $overdue === []
            ? ['status' => self::HEALTHY, 'message' => 'The scheduler is running.', 'details' => ['last_started_at' => $last->started_at->toIso8601String()]]
            : ['status' => self::DEGRADED, 'message' => 'The scheduler runs, but these commands missed their time: '.implode(', ', $overdue).'.', 'details' => ['last_started_at' => $last->started_at->toIso8601String(), 'overdue' => $overdue]];
    }
}
