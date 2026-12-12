<?php

declare(strict_types=1);

namespace App\Services\Ai\Usage;

use App\Data\Ai\ModelRates;
use App\Data\Ai\TokenUsage;

/** Work out what a call's tokens cost in dollars. */
final class UsagePricer
{
    /**
     * Price the tokens; cached tokens without their own price pay the input price times the configured multiplier.
     */
    public function dollars(TokenUsage $usage, ModelRates $rates): float
    {
        $rates = $rates->forInputTokens($usage->inputTokens);
        $cacheRead = $rates->cacheRead ?? $rates->input * config()->float('ai.pricing.cache_price_fallback.read', 1.0);
        $cacheWrite = $rates->cacheWrite ?? $rates->input * config()->float('ai.pricing.cache_price_fallback.write', 1.0);

        return ($usage->uncachedInputTokens() * $rates->input
            + $usage->cacheReadInputTokens * $cacheRead
            + $usage->cacheWriteInputTokens * $cacheWrite
            + $usage->outputTokens * $rates->output) / 1_000_000;
    }
}
