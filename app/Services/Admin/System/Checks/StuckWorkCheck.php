<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use App\Services\Admin\System\StuckWork;

/** Check no work is stuck: runs, waits and trigger events. */
final readonly class StuckWorkCheck implements HealthCheck
{
    public function __construct(private StuckWork $stuck) {}

    /** Get the check's name. */
    public function name(): string
    {
        return 'stuck_work';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        $report = $this->stuck->report();
        $status = $report['total'] === 0 ? self::HEALTHY : ($report['total'] >= config()->integer('super_admin_health.stuck.critical_count') ? self::DOWN : self::DEGRADED);

        return ['status' => $status, 'message' => $report['total'] === 0 ? 'Nothing is stuck.' : "{$report['total']} items look stuck.", 'details' => array_map(fn (array $group): int => $group['count'], $report['groups'])];
    }
}
