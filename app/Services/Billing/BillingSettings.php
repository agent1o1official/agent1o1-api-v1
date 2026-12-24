<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Billing\BillingSetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * Billing settings super admins may change without a deploy: which intervals are on sale, the free credit, trial and spend guard rules, and how unverified model prices are handled.
 *
 * Each stored value overrides the config key of the same name, so every reader
 * keeps reading config. A change takes effect on the next decision; nothing
 * already granted or bought is touched.
 */
final readonly class BillingSettings
{
    /** The settings that may be changed, and their type. */
    public const array ALLOWED = [
        'billing.intervals.monthly' => 'bool',
        'billing.intervals.quarterly' => 'bool',
        'billing.intervals.yearly' => 'bool',
        'billing.intervals.lifetime' => 'bool',
        'billing.free_credits.one_per_owner' => 'bool',
        'billing.free_credits.require_verified_email' => 'bool',
        'billing.trials.one_per_user' => 'bool',
        'billing.trials.one_per_card' => 'bool',
        'billing.trials.block_prepaid_cards' => 'bool',
        'billing.abuse.block_disposable_email' => 'bool',
        'billing.abuse.max_free_claims_per_network_per_day' => 'int',
        'billing.guardrails.enabled' => 'bool',
        'billing.guardrails.kill_switch' => 'string',
        'billing.guardrails.free_tier_daily_budget_usd' => 'float',
        'billing.guardrails.platform_daily_budget_usd' => 'float',
        'billing.guardrails.platform_hard_stop_ratio' => 'float',
        'ai.pricing.price_enforcement' => 'string',
        'ai.pricing.unpriced_fallback.mode' => 'string',
    ];

    private const string CACHE_KEY = 'billing.settings';

    /** Put the stored values over config. */
    public function apply(): void
    {
        $overrides = $this->overrides();

        if ($overrides !== []) {
            config($overrides);
        }
    }

    /**
     * Get the current value of each setting under a prefix.
     *
     * @return array<string, mixed>
     */
    public function current(string $prefix): array
    {
        $values = [];

        foreach (array_keys(self::ALLOWED) as $key) {
            if (str_starts_with($key, $prefix)) {
                $values[substr($key, strlen($prefix))] = config($key);
            }
        }

        return $values;
    }

    /**
     * Store settings and apply them now, getting what they were before.
     *
     * @param  array<string, mixed>  $values
     *
     * @return array<string, mixed>
     */
    public function set(array $values): array
    {
        $before = [];

        foreach ($values as $key => $value) {
            $type = self::ALLOWED[$key] ?? null;

            if ($type === null) {
                continue;
            }

            $before[$key] = config($key);
            $typed = match ($type) {
                'bool' => (bool) $value,
                'int' => is_numeric($value) ? (int) $value : 0,
                'string' => is_scalar($value) ? (string) $value : '',
                default => is_numeric($value) ? (float) $value : 0.0,
            };
            BillingSetting::query()->updateOrCreate(['key' => $key], ['value' => $typed]);
            config([$key => $typed]);
        }

        Cache::forget(self::CACHE_KEY);

        return $before;
    }

    /**
     * Get the stored values, or none while the table doesn't exist yet.
     *
     * @return array<string, mixed>
     */
    private function overrides(): array
    {
        try {
            /** @var array<string, mixed> */
            return Cache::remember(self::CACHE_KEY, 300, fn (): array => BillingSetting::query()->whereIn('key', array_keys(self::ALLOWED))->pluck('value', 'key')->all());
        } catch (QueryException) {
            return [];
        }
    }
}
