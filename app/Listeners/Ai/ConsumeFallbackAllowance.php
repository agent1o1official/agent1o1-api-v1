<?php

declare(strict_types=1);

namespace App\Listeners\Ai;

use App\Services\Ai\Routing\EndpointRateLimiter;
use App\Services\Ai\Routing\PendingFallbacks;
use Laravel\Ai\Events\AgentFailedOver;

/** Charge a fallback endpoint's request allowance when a failed call is about to move on to it. */
final readonly class ConsumeFallbackAllowance
{
    /**
     * Create a new listener instance.
     */
    public function __construct(private PendingFallbacks $fallbacks, private EndpointRateLimiter $limiter) {}

    /**
     * Handle the event.
     */
    public function handle(AgentFailedOver $event): void
    {
        $next = $this->fallbacks->next();

        if ($next !== null && $next['workspaceId'] !== null) {
            $this->limiter->attempt($next['provider'], $next['workspaceId']);
        }
    }
}
