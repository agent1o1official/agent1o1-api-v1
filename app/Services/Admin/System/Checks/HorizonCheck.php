<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

/** Check Horizon's workers are up and not paused, when the queues run on Redis. */
final readonly class HorizonCheck implements HealthCheck
{
    /** Get the check's name. */
    public function name(): string
    {
        return 'horizon';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        if (config()->string('queue.default') !== 'redis') {
            return ['status' => self::SKIPPED, 'message' => 'Queues do not run on Horizon here.'];
        }

        try {
            $masters = array_values(resolve(MasterSupervisorRepository::class)->all());
        } catch (Throwable $exception) {
            return ['status' => self::DOWN, 'message' => 'Horizon could not be read: '.$exception->getMessage()];
        }

        if ($masters === []) {
            return ['status' => self::DOWN, 'message' => 'Horizon is not running, so no queued work is done.'];
        }

        $paused = array_filter($masters, fn (mixed $master): bool => is_object($master) && ($master->status ?? null) === 'paused');

        return $paused === []
            ? ['status' => self::HEALTHY, 'message' => 'Horizon is running.', 'details' => ['masters' => count($masters)]]
            : ['status' => self::DEGRADED, 'message' => 'Horizon is paused.', 'details' => ['masters' => count($masters), 'paused' => count($paused)]];
    }
}
