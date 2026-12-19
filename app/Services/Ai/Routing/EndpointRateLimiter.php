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
        $limits = $this->endpoints->limitsFor($provider);

        if ($limits === null) {
            return null;
        }

        $buckets = array_filter([
            $limits['workspace'] === null ? null : ["endpoint-limit:{$provider}:{$workspaceId}", $limits['workspace']],
            $limits['total'] === null ? null : ["endpoint-limit:{$provider}:total", $limits['total']],
        ]);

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
}
