<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;

/** Check the server has free disk space. */
final readonly class DiskCheck implements HealthCheck
{
    /** Get the check's name. */
    public function name(): string
    {
        return 'disk';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        $path = config()->string('super_admin_health.disk.path');
        $free = @disk_free_space($path);
        $total = @disk_total_space($path);

        if ($free === false || $total === false || $total <= 0) {
            return ['status' => self::SKIPPED, 'message' => 'Disk space could not be read here.'];
        }

        $percent = round($free / $total * 100, 1);
        $status = $percent < config()->integer('super_admin_health.disk.free_percent_critical') ? self::DOWN : ($percent < config()->integer('super_admin_health.disk.free_percent_warning') ? self::DEGRADED : self::HEALTHY);

        return ['status' => $status, 'message' => "{$percent}% of the disk is free.", 'details' => ['free_bytes' => (int) $free, 'total_bytes' => (int) $total]];
    }
}
