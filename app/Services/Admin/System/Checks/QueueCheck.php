<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use App\Services\Admin\System\FailedJobs;
use App\Services\Admin\System\QueueInspector;

/** Check queues are not piling up and failed jobs are few. */
final readonly class QueueCheck implements HealthCheck
{
    public function __construct(private QueueInspector $queues, private FailedJobs $failedJobs) {}

    /** Get the check's name. */
    public function name(): string
    {
        return 'queues';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        $queues = $this->queues->queues();
        $failed = $this->failedJobs->count();
        $busiest = $queues === [] ? 0 : max(array_column($queues, 'size'));
        $sizeStatus = $busiest >= config()->integer('super_admin_health.queues.size_critical') ? self::DOWN : ($busiest >= config()->integer('super_admin_health.queues.size_warning') ? self::DEGRADED : self::HEALTHY);
        $failedStatus = $failed >= config()->integer('super_admin_health.queues.failed_jobs_critical') ? self::DOWN : ($failed >= config()->integer('super_admin_health.queues.failed_jobs_warning') ? self::DEGRADED : self::HEALTHY);
        $status = in_array(self::DOWN, [$sizeStatus, $failedStatus], true) ? self::DOWN : (in_array(self::DEGRADED, [$sizeStatus, $failedStatus], true) ? self::DEGRADED : self::HEALTHY);

        return ['status' => $status, 'message' => $status === self::HEALTHY ? 'Queues are moving.' : "Largest queue holds {$busiest} jobs; {$failed} failed jobs wait for attention.", 'details' => ['queues' => $queues, 'failed_jobs' => $failed]];
    }
}
