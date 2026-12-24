<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Models\Ai\AiProviderSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Which AI providers take workspace keys and one-click connections, from config/byok.php and an admin's overrides.
 */
final class AiProviderSettings
{
    private const string CACHE_KEY = 'ai-provider-settings';

    private const int CACHE_TTL_SECONDS = 300;

    /** Forget the cached overrides, after an admin changes them. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Determine whether config/byok.php describes the provider. */
    public function isSupported(string $provider): bool
    {
        return is_array(config("byok.providers.{$provider}"));
    }

    /** Determine whether workspaces may add keys for the provider. */
    public function byokEnabled(string $provider): bool
    {
        return $this->isSupported($provider) && ($this->row($provider)['byok_enabled'] ?? true) === true;
    }

    /**
     * Get the providers workspaces may add keys for, in config order.
     *
     * @return list<string>
     */
    public function enabledProviders(): array
    {
        $providers = config('byok.providers');

        return array_values(array_filter(array_map(strval(...), array_keys(is_array($providers) ? $providers : [])), $this->byokEnabled(...)));
    }

    /** Determine whether one-click connect is offered for the provider. */
    public function connectEnabled(string $provider): bool
    {
        if (! $this->byokEnabled($provider) || config("byok.providers.{$provider}.connect") === null) {
            return false;
        }

        $override = $this->row($provider)['connect_enabled'] ?? null;

        return is_bool($override) ? $override : config()->boolean("byok.providers.{$provider}.connect.enabled", false);
    }

    /** Get the provider's free-tier note, if any. */
    public function freeTierNote(string $provider): ?string
    {
        $note = $this->row($provider)['free_tier_note'] ?? config("byok.providers.{$provider}.free_tier");

        return is_string($note) ? $note : null;
    }

    /** Get what members are told while the provider is switched off. */
    public function disabledMessage(string $provider): string
    {
        $message = $this->row($provider)['disabled_message'] ?? null;

        return is_string($message) ? $message : $this->label($provider)." isn't available right now. Keys you added are kept and used again once it is back.";
    }

    /** Determine whether the provider is shown first. */
    public function featured(string $provider): bool
    {
        return ($this->row($provider)['featured'] ?? false) === true;
    }

    /** Get the provider's position in the list, if set. */
    public function sortOrder(string $provider): ?int
    {
        $order = $this->row($provider)['sort_order'] ?? null;

        return is_int($order) ? $order : null;
    }

    /**
     * Get the OAuth app a one-click connection signs in with: the admin's, else config's.
     *
     * @return array{client_id: ?string, client_secret: ?string}
     */
    public function connectClient(string $provider): array
    {
        $stored = AiProviderSetting::query()->where('provider', $provider)->first();
        $id = $stored?->getAttribute('connect_client_id');

        if (is_string($id) && $id !== '') {
            $secret = $stored->getAttribute('connect_client_secret');

            return ['client_id' => $id, 'client_secret' => is_string($secret) && $secret !== '' ? $secret : null];
        }

        $id = config("byok.providers.{$provider}.connect.client_id");
        $secret = config("byok.providers.{$provider}.connect.client_secret");

        return ['client_id' => is_string($id) && $id !== '' ? $id : null, 'client_secret' => is_string($secret) && $secret !== '' ? $secret : null];
    }

    /** Get the provider's name. */
    public function label(string $provider): string
    {
        $label = config("byok.providers.{$provider}.label");

        return is_string($label) ? $label : Str::headline($provider);
    }

    /**
     * Get an admin's overrides for a provider.
     *
     * @return ?array<string, mixed>
     */
    private function row(string $provider): ?array
    {
        /** @var array<string, array<string, mixed>> $rows */
        $rows = Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, fn (): array => AiProviderSetting::query()->get()
            ->mapWithKeys(fn (AiProviderSetting $setting): array => [$setting->provider => $setting->only(['byok_enabled', 'connect_enabled', 'featured', 'sort_order', 'free_tier_note', 'disabled_message'])])
            ->all());

        return $rows[$provider] ?? null;
    }
}
