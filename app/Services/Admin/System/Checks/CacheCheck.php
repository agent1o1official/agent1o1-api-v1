<?php

declare(strict_types=1);

namespace App\Services\Admin\System\Checks;

use App\Contracts\Admin\HealthCheck;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Check the cache keeps what is put in it. */
final readonly class CacheCheck implements HealthCheck
{
    /** Get the check's name. */
    public function name(): string
    {
        return 'cache';
    }

    /**
     * Probe.
     *
     * @return array{status: string, message: string, details?: array<string, mixed>}
     */
    public function run(): array
    {
        $key = 'health-check:'.Str::random(8);
        Cache::put($key, 'ok', 10);
        $ok = Cache::get($key) === 'ok';
        Cache::forget($key);

        return $ok ? ['status' => self::HEALTHY, 'message' => 'The cache works.', 'details' => ['store' => config()->string('cache.default')]] : ['status' => self::DOWN, 'message' => 'The cache did not keep a value.'];
    }
}
