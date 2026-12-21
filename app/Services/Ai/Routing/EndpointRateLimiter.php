<?php

declare(strict_types=1);

namespace App\Services\Ai\Routing;

use App\Models\Ai\AiEndpoint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/** Keep calls to an operator endpoint within its per-workspace and total requests per minute, counting those turned away each day. */
final readonly class EndpointRateLimiter
{
    public function __construct(
        private OperatorEndpoints $endpoints,
    ) {}

    /** Count a call, or get the seconds to wait when a limit is reached. */
    public function attempt(string $provider, string $workspaceId): ?int
    {
        $buckets = $this->buckets($provider, $workspaceId);

        foreach ($buckets as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $rejected = AiEndpoint::rejectedKey($provider);
                Cache::add($rejected, 0, now()->addDays(2));
                Cache::increment($rejected);

                return max(1, RateLimiter::availableIn($key));
            }
        }

        foreach ($buckets as [$key]) {
            RateLimiter::hit($key, 60);
        }

        return null;
    }

    /** Get the seconds to wait when a limit is already reached, without counting a call. */
    public function wait(string $provider, string $workspaceId): ?int
    {
        foreach ($this->buckets($provider, $workspaceId) as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return max(1, RateLimiter::availableIn($key));
            }
        }

        return null;
    }

    /**
     * Get the endpoint's limit buckets: a cache key and its requests per minute.
     *
     * @return list<array{string, int}>
     */
    private function buckets(string $provider, string $workspaceId): array
    {
        $limits = $this->endpoints->limitsFor($provider);

        if ($limits === null) {
            return [];
        }

        return array_values(array_filter([
            $limits['workspace'] === null ? null : ["endpoint-limit:{$provider}:{$workspaceId}", $limits['workspace']],
            $limits['total'] === null ? null : ["endpoint-limit:{$provider}:total", $limits['total']],
        ]));
    }
}
