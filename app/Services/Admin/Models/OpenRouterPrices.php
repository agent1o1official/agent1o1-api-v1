<?php

declare(strict_types=1);

namespace App\Services\Admin\Models;

/**
 * OpenRouter lists prices in US dollars per token; everything here works in
 * dollars per million tokens. Shared by the price sync and model discovery,
 * so both read the list the same way.
 */
final class OpenRouterPrices
{
    /**
     * The per-million rates of one model's `pricing` block, or null when it
     * has no numeric prompt and completion price.
     *
     * @param  array<string, mixed>|null  $pricing
     *
     * @return array{input: float, output: float, cache_read: float|null, cache_write: float|null}|null
     */
    public static function perMillion(?array $pricing): ?array
    {
        if (! isset($pricing['prompt'], $pricing['completion']) || ! is_numeric($pricing['prompt']) || ! is_numeric($pricing['completion'])) {
            return null;
        }

        return [
            'input' => self::convert($pricing['prompt']),
            'output' => self::convert($pricing['completion']),
            'cache_read' => is_numeric($pricing['input_cache_read'] ?? null) ? self::convert($pricing['input_cache_read']) : null,
            'cache_write' => is_numeric($pricing['input_cache_write'] ?? null) ? self::convert($pricing['input_cache_write']) : null,
        ];
    }

    private static function convert(int|float|string $perToken): float
    {
        return round((float) $perToken * 1_000_000, 6);
    }
}
