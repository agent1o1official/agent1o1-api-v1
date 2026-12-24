<?php

declare(strict_types=1);

namespace App\Services\Ai\Catalog;

use App\Data\Ai\ModelRates;
use App\Models\Ai\ModelPrice;
use App\Models\Ai\ModelPriceVersion;
use App\Models\Ai\ModelRoute;
use Illuminate\Support\Facades\Cache;

/**
 * The price book: what each provider charges for each model, read from model_prices and cached briefly.
 */
final class ModelPrices
{
    private const string CACHE_KEY = 'model-prices:all';

    private const string TIERS_CACHE_KEY = 'model-prices:tiers';

    private const int CACHE_TTL_SECONDS = 300;

    /** Get a model's price, or null when it has none. */
    public function for(?string $provider, ?string $model): ?ModelRates
    {
        return $provider === null || $model === null ? null : ($this->all()["{$provider}:{$model}"] ?? null);
    }

    /**
     * Get the price an unpriced model is billed at: the dearest price of its cost tier, or the configured fallback.
     *
     * High on purpose, so a missing price overcharges instead of losing money.
     * In "flat" mode every unpriced model pays the configured fallback.
     */
    public function fallbackFor(?string $provider, ?string $model): ModelRates
    {
        if (config()->string('ai.pricing.unpriced_fallback.mode', 'tier_max') === 'flat') {
            return new ModelRates(config()->float('ai.pricing.unpriced_fallback.input', 15.0), config()->float('ai.pricing.unpriced_fallback.output', 75.0));
        }

        $tiers = $this->tiers();
        $tier = $tiers["{$provider}:{$model}"] ?? null;
        $input = 0.0;
        $output = 0.0;

        if ($tier !== null) {
            foreach ($this->all() as $key => $rates) {
                if (($tiers[$key] ?? null) === $tier) {
                    $input = max($input, $rates->input);
                    $output = max($output, $rates->output);
                }
            }
        }

        if ($input <= 0 && $output <= 0) {
            $input = config()->float('ai.pricing.unpriced_fallback.input', 15.0);
            $output = config()->float('ai.pricing.unpriced_fallback.output', 75.0);
        }

        return new ModelRates($input, $output);
    }

    /** Forget the cached price book, after a price changes. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::TIERS_CACHE_KEY);
    }

    /**
     * Get every price, keyed by provider and model.
     *
     * @return array<string, ModelRates>
     */
    private function all(): array
    {
        /** @var array<string, ModelRates> */
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, function (): array {
            $versions = ModelPriceVersion::query()->whereNull('effective_to')->pluck('id', 'model_price_id');
            $prices = [];

            foreach (ModelPrice::query()->get() as $price) {
                $version = $versions[$price->id] ?? null;
                $prices["{$price->provider}:{$price->model_id}"] = new ModelRates(
                    $price->input_per_mtok,
                    $price->output_per_mtok,
                    $price->cache_read_per_mtok,
                    $price->cache_write_per_mtok,
                    $price->long_context_threshold,
                    $price->long_input_per_mtok,
                    $price->long_output_per_mtok,
                    $price->status,
                    is_string($version) ? $version : null,
                );
            }

            return $prices;
        });
    }

    /**
     * Get the cost tier of each priced route, keyed by provider and model.
     *
     * @return array<string, int>
     */
    private function tiers(): array
    {
        /** @var array<string, int> */
        return Cache::remember(self::TIERS_CACHE_KEY, self::CACHE_TTL_SECONDS, function (): array {
            $tiers = [];

            foreach (ModelRoute::query()->with('modelCatalog')->get() as $route) {
                if ($route->modelCatalog->cost_tier !== null) {
                    $tiers["{$route->execution_provider}:{$route->execution_model_id}"] = $route->modelCatalog->cost_tier;
                }
            }

            return $tiers;
        });
    }
}
