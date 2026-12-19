<?php

declare(strict_types=1);

namespace App\Services\Ai\Connect;

use App\Contracts\Ai\AiProviderConnector;
use App\Services\Ai\Providers\AiProviderSettings;

/** Find the one-click connector of an AI provider, as config/byok.php names its driver. */
final readonly class AiProviderConnectors
{
    public function __construct(
        private AiProviderSettings $settings,
    ) {}

    /** Get the provider's connector when it is switched on. */
    public function enabled(string $provider): ?AiProviderConnector
    {
        $connector = $this->for($provider);

        return $connector?->isEnabled() === true ? $connector : null;
    }

    /** Get the provider's connector, switched on or not. */
    public function for(string $provider): ?AiProviderConnector
    {
        return match (config("byok.providers.{$provider}.connect.driver")) {
            'openrouter' => new OpenRouterConnector($this->settings),
            'oauth' => new OAuthAiProviderConnector($provider, $this->settings),
            default => null,
        };
    }
}
