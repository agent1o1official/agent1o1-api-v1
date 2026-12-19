<?php

declare(strict_types=1);

namespace App\Services\Ai\Routing;

use App\Models\Ai\AiProviderCredential;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laravel\Ai\AiManager;

/**
 * Register a workspace's own AI key with Laravel AI as a provider of its own, named byok-{key id}.
 *
 * The call then runs on the provider's driver with the workspace's key, and the
 * name tells pricing and usage the call was on the workspace's key.
 */
final readonly class KeyRegistry
{
    public const string PREFIX = 'byok-';

    /** Settings shared with the platform's provider, such as its URL or Azure deployment. */
    private const array SHARED_CONFIG_KEYS = ['driver', 'url', 'api_version', 'deployment', 'embedding_deployment', 'image_deployment', 'models', 'region'];

    public function __construct(
        private AiManager $ai,
    ) {}

    /** Determine whether a provider name is a workspace key. */
    public static function isOwnKey(mixed $provider): bool
    {
        return is_string($provider) && str_starts_with($provider, self::PREFIX);
    }

    /** Get the provider a workspace key belongs to, such as anthropic for byok-{id}. */
    public static function underlyingProvider(mixed $provider): ?string
    {
        if (! is_string($provider) || ! self::isOwnKey($provider)) {
            return null;
        }

        $id = substr($provider, strlen(self::PREFIX));

        if (! Str::isUuid($id)) {
            return null;
        }

        $underlying = once(fn (): mixed => AiProviderCredential::query()->whereKey($id)->value('execution_provider'));

        return is_string($underlying) ? $underlying : null;
    }

    /** Register a key and get its provider name; null when it was removed meanwhile. */
    public function register(string $credentialId): ?string
    {
        $credential = AiProviderCredential::query()->find($credentialId);

        if ($credential === null) {
            return null;
        }

        $provider = $credential->execution_provider;
        $platform = config("ai.providers.{$provider}");
        $overrides = $credential->isOAuth() ? config("byok.providers.{$provider}.connect.provider_overrides") : null;
        $name = self::PREFIX.$credential->id;

        $this->ai->build([
            'driver' => $provider,
            ...Arr::only(is_array($platform) ? $platform : [], self::SHARED_CONFIG_KEYS),
            ...is_array($overrides) ? $overrides : [],
            'store' => false,
            'name' => $name,
            'key' => $credential->apiKey(),
        ]);

        if ($credential->last_used_at === null || $credential->last_used_at->diffInSeconds(now()) > 300) {
            AiProviderCredential::query()->whereKey($credential->id)->update(['last_used_at' => now()]);
        }

        return $name;
    }
}
