<?php

declare(strict_types=1);

namespace App\Services\Admin\Models\Discovery\Sources;

use App\Contracts\Admin\ProviderModelSource;
use App\Services\Admin\Models\Discovery\Sources\Concerns\BuildsProviderRequests;
use App\Services\Admin\Models\Discovery\Sources\Concerns\NormalizesModels;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;

/**
 * A source described by an entry of `config('model_discovery.sources')`:
 * where its list is, and the platform key (from `config/ai.php`) it is read
 * with.
 */
abstract class ConfiguredSource implements ProviderModelSource
{
    use BuildsProviderRequests, NormalizesModels;

    /**
     * @param  array{driver: string, url?: string, key?: string|null, needs_key?: bool, brand?: string, enabled?: bool, region?: string, api_version?: string}  $config
     */
    public function __construct(protected readonly string $provider, protected readonly array $config) {}

    public function provider(): string
    {
        return $this->provider;
    }

    public function label(): string
    {
        return Cast::string(config("byok.providers.{$this->provider}.label", Str::headline($this->provider)));
    }

    public function driver(): string
    {
        return $this->config['driver'];
    }

    public function isAvailable(): bool
    {
        if (! ($this->config['enabled'] ?? true) || blank($this->url())) {
            return false;
        }

        return ! ($this->config['needs_key'] ?? true) || filled($this->key());
    }

    public function secrets(): array
    {
        $key = $this->key();

        return $key !== null && strlen($key) >= 4 ? [$key] : [];
    }

    protected function key(): ?string
    {
        $key = $this->config['key'] ?? config("ai.providers.{$this->provider}.key");

        return is_string($key) && $key !== '' ? $key : null;
    }

    protected function url(): ?string
    {
        $url = $this->config['url'] ?? null;

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * The maker of every model a direct provider lists, if config names one.
     */
    protected function fixedBrand(): ?string
    {
        return isset($this->config['brand']) ? strtolower((string) $this->config['brand']) : null;
    }
}
