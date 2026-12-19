<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use Illuminate\Support\Facades\Redis;
use Throwable;

/** Check Redis answers, when the cache, queues or sessions use it. */
final readonly class RedisCheck implements HealthCheck
{
    /** Get the check's name. */
    public function name(): string
    {
        return 'redis';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        $users = array_keys(array_filter(['cache' => config('cache.default'), 'queue' => config('queue.default'), 'session' => config('session.driver'), 'broadcasting' => config('broadcasting.default')], fn (mixed $driver): bool => $driver === 'redis'));

        if ($users === []) {
            return ['status' => self::SKIPPED, 'message' => 'Nothing uses Redis here.'];
        }

        try {
            Redis::connection()->ping();
        } catch (Throwable $exception) {
            return ['status' => self::DOWN, 'message' => 'Redis did not answer: '.$exception->getMessage(), 'details' => ['used_by' => $users]];
        }

        return ['status' => self::HEALTHY, 'message' => 'Redis answers.', 'details' => ['used_by' => $users]];
    }
}
