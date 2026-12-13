<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use App\Models\Admin\ScheduledCommandRun;

/** Check the scheduler is running, from the last scheduled command it started. */
final readonly class SchedulerCheck implements HealthCheck
{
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

        return $age > config()->integer('super_admin_health.scheduler.stale_seconds')
            ? ['status' => self::DOWN, 'message' => "Nothing scheduled has started for {$age} seconds; the scheduler looks stopped.", 'details' => ['last_started_at' => $last->started_at->toIso8601String()]]
            : ['status' => self::HEALTHY, 'message' => 'The scheduler is running.', 'details' => ['last_started_at' => $last->started_at->toIso8601String()]];
    }
}
