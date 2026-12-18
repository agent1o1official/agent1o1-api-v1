<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use App\Contracts\Admin\HealthCheck;
use App\Models\Admin\SystemHealthSnapshot;
use App\Services\Admin\System\Checks\CacheCheck;
use App\Services\Admin\System\Checks\DatabaseCheck;
use App\Services\Admin\System\Checks\DiskCheck;
use App\Services\Admin\System\Checks\EnvironmentCheck;
use App\Services\Admin\System\Checks\HorizonCheck;
use App\Services\Admin\System\Checks\MailCheck;
use App\Services\Admin\System\Checks\PaymentsCheck;
use App\Services\Admin\System\Checks\QueueCheck;
use App\Services\Admin\System\Checks\RedisCheck;
use App\Services\Admin\System\Checks\ReverbCheck;
use App\Services\Admin\System\Checks\SchedulerCheck;
use App\Services\Admin\System\Checks\SetupDataCheck;
use App\Services\Admin\System\Checks\StorageCheck;
use App\Services\Admin\System\Checks\StuckWorkCheck;
use Illuminate\Support\Str;
use Throwable;

/** Run the health checks, each guarded and timed, and keep their answers over time. */
final readonly class HealthChecks
{
    /** @var list<class-string<HealthCheck>> */
    public const array CHECKS = [DatabaseCheck::class, CacheCheck::class, QueueCheck::class, SchedulerCheck::class, StorageCheck::class, DiskCheck::class, MailCheck::class, PaymentsCheck::class, StuckWorkCheck::class, EnvironmentCheck::class, SetupDataCheck::class, HorizonCheck::class, RedisCheck::class, ReverbCheck::class];

    /**
     * Run every check.
     *
     * @return array{status: string, checked_at: string, checks: array<string, array{status: string, message: string, details: array<string, mixed>, latency_ms: int}>}
     */
    public function run(): array
    {
        $results = [];

        foreach (self::CHECKS as $class) {
            $check = resolve($class);
            $results[$check->name()] = $this->execute($check);
        }

        $statuses = array_column($results, 'status');
        $overall = in_array(HealthCheck::DOWN, $statuses, true) ? HealthCheck::DOWN : (in_array(HealthCheck::DEGRADED, $statuses, true) ? HealthCheck::DEGRADED : HealthCheck::HEALTHY);

        return ['status' => $overall, 'checked_at' => now()->toIso8601String(), 'checks' => $results];
    }

    /** Run every check and keep the answer, dropping snapshots past their keep. */
    public function snapshot(): SystemHealthSnapshot
    {
        $result = $this->run();
        SystemHealthSnapshot::query()->where('created_at', '<', now()->subDays(config()->integer('super_admin_health.snapshots.keep_days')))->delete();

        return SystemHealthSnapshot::query()->create(['status' => $result['status'], 'checks' => $result['checks']]);
    }

    /**
     * Run one check, timing it and turning a throw into "down".
     *
     * @return array{status: string, message: string, details: array<string, mixed>, latency_ms: int}
     */
    private function execute(HealthCheck $check): array
    {
        $started = hrtime(true);

        try {
            $result = $check->run();
        } catch (Throwable $e) {
            $result = ['status' => HealthCheck::DOWN, 'message' => Str::limit($e->getMessage(), 200, '')];
        }

        $latency = (int) round((hrtime(true) - $started) / 1_000_000);

        if ($latency > config()->integer('super_admin_health.check_timeout') * 1000 && $result['status'] === HealthCheck::HEALTHY) {
            $result['status'] = HealthCheck::DEGRADED;
            $result['message'] .= " It took {$latency} ms to answer.";
        }

        return ['status' => $result['status'], 'message' => $result['message'], 'details' => $result['details'] ?? [], 'latency_ms' => $latency];
    }
}
