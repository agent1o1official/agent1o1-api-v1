<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery;

use App\Contracts\Admin\ProviderModelSource;
use App\Models\Ai\AiEndpoint;
use App\Services\Admin\Models\Discovery\Sources\AnthropicSource;
use App\Services\Admin\Models\Discovery\Sources\AzureSource;
use App\Services\Admin\Models\Discovery\Sources\BedrockSource;
use App\Services\Admin\Models\Discovery\Sources\EndpointSource;
use App\Services\Admin\Models\Discovery\Sources\GeminiSource;
use App\Services\Admin\Models\Discovery\Sources\OllamaSource;
use App\Services\Admin\Models\Discovery\Sources\OpenAiCompatibleSource;
use App\Services\Admin\Models\Discovery\Sources\OpenRouterSource;
use App\Services\Integrations\Nodes\Cast;

/**
 * Every provider model discovery can list: the `config/model_discovery.php`
 * sources, then one per operator endpoint (an endpoint whose slug is also a
 * configured source is left to the configured one).
 */
class ProviderModelSources
{
    /**
     * @return list<ProviderModelSource>
     */
    public function all(): array
    {
        $sources = [];

        foreach ((array) config('model_discovery.sources', []) as $provider => $config) {
            $source = $this->make((string) $provider, Cast::array($config));

            if ($source instanceof ProviderModelSource) {
                $sources[$source->provider()] = $source;
            }
        }

        foreach (AiEndpoint::query()->orderBy('slug')->get() as $endpoint) {
            $sources[$endpoint->slug] ??= new EndpointSource($endpoint);
        }

        return array_values($sources);
    }

    public function for(string $provider): ?ProviderModelSource
    {
        foreach ($this->all() as $source) {
            if ($source->provider() === $provider) {
                return $source;
            }
        }

        return null;
    }

    /**
     * The sources the platform can read right now.
     *
     * @return list<ProviderModelSource>
     */
    public function available(): array
    {
        return array_values(array_filter($this->all(), fn (ProviderModelSource $source): bool => $source->isAvailable()));
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function make(string $provider, array $config): ?ProviderModelSource
    {
        $text = fn (string $key): ?string => is_string($config[$key] ?? null) ? $config[$key] : null;
        $config = array_filter([
            'driver' => (string) $text('driver'),
            'url' => $text('url'),
            'key' => $text('key'),
            'needs_key' => isset($config['needs_key']) ? (bool) $config['needs_key'] : null,
            'brand' => $text('brand'),
            'enabled' => isset($config['enabled']) ? (bool) $config['enabled'] : null,
            'region' => $text('region'),
            'api_version' => $text('api_version'),
        ], fn (mixed $value): bool => $value !== null);

        return match ($config['driver']) {
            'openrouter' => new OpenRouterSource($provider, $config),
            'openai_compatible' => new OpenAiCompatibleSource($provider, $config),
            'anthropic' => new AnthropicSource($provider, $config),
            'gemini' => new GeminiSource($provider, $config),
            'ollama' => new OllamaSource($provider, $config),
            'bedrock' => new BedrockSource($provider, $config),
            'azure' => new AzureSource($provider, $config),
            default => null,
        };
    }
}
