<?php

declare(strict_types=1);

namespace App\Services\Ai\Catalog;

use App\Models\Ai\ModelCatalog;
use App\Services\Ai\Routing\OperatorEndpoints;
use App\Services\Ai\Routing\ProviderPauses;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Turn a catalogue model into the providers that run it, first choice first.
 *
 * A retired model with a replacement is served by the replacement, up to a few
 * hops. Chains are cached until the catalogue changes.
 */
final class ModelCatalogResolver
{
    public const string VERSION_KEY = 'model-catalog:version';

    private const int CACHE_TTL_SECONDS = 300;

    private const int MAX_REPLACEMENT_HOPS = 3;

    /**
     * Get the provider chain of a catalogue model, mapping each provider to its model id.
     *
     * @return array<string, string>
     *
     * @throws RuntimeException when the model has no enabled route
     */
    public function providerChain(string $slug): array
    {
        $chain = $this->chain($slug);

        return $chain !== [] ? $chain : throw new RuntimeException("Model catalog entry [{$slug}] has no enabled execution route.");
    }

    /**
     * Get the provider chain, or none when the model can't run.
     *
     * @return array<string, string>
     */
    public function chain(string $slug): array
    {
        $version = Cache::get(self::VERSION_KEY, 0);

        /** @var array<string, string> */
        return Cache::remember('model-catalog-chain:'.(is_scalar($version) ? (string) $version : '0').':'.$slug, self::CACHE_TTL_SECONDS, fn (): array => $this->resolve($slug));
    }

    /**
     * Determine whether the platform can call a provider now: it has a key (Ollama needs none), and it isn't paused.
     *
     * An admin's operator endpoint is registered on the way.
     */
    public static function providerIsConfigured(string $provider, bool $ignoringPause = false): bool
    {
        if (! $ignoringPause && resolve(ProviderPauses::class)->isPaused($provider)) {
            return false;
        }

        resolve(OperatorEndpoints::class)->ensureRegistered($provider);
        $config = config("ai.providers.{$provider}");

        return is_array($config) && (filled($config['key'] ?? null) || ($config['driver'] ?? null) === 'ollama');
    }

    /** Forget every cached chain, after the catalogue or its routes change. */
    public static function forgetAll(): void
    {
        // The database cache store won't increment a key that doesn't exist yet.
        Cache::add(self::VERSION_KEY, 0);
        Cache::increment(self::VERSION_KEY);
    }

    /**
     * Read a model's enabled routes, following replacements.
     *
     * @return array<string, string>
     */
    private function resolve(string $slug, int $depth = 0): array
    {
        $catalog = ModelCatalog::query()->where('slug', $slug)->first();

        if ($catalog === null) {
            return [];
        }

        if ($catalog->hasHandedOver() && $depth < self::MAX_REPLACEMENT_HOPS) {
            return $this->resolve((string) $catalog->replacement_slug, $depth + 1);
        }

        if (! $catalog->is_active) {
            return [];
        }

        $chain = [];

        foreach ($catalog->routes()->where('is_enabled', true)->get() as $route) {
            $chain[$route->execution_provider] ??= $route->execution_model_id;
        }

        return $chain;
    }
}
