<?php

declare(strict_types=1);

namespace App\Services\Ai\Routing;

use App\Models\Ai\AiProviderPause;
use Illuminate\Support\Facades\Cache;

/** The AI providers an admin has paused, cached briefly. */
final class ProviderPauses
{
    private const string CACHE_KEY = 'ai-provider-pauses';

    /** Forget the cached pauses. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Determine whether a provider is paused. */
    public function isPaused(string $provider): bool
    {
        return array_key_exists($provider, $this->all());
    }

    /**
     * Get the paused providers and why.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        /** @var array<string, string> */
        return Cache::remember(self::CACHE_KEY, 300, fn (): array => AiProviderPause::query()->pluck('reason', 'provider')->all());
    }
}
