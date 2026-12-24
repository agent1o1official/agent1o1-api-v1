<?php

declare(strict_types=1);

namespace App\Contracts\Admin;

use App\Services\Admin\Models\Discovery\DiscoveredModel;
use Throwable;

/**
 * Reads one provider's model list for model discovery. Implementations are
 * picked by `config('model_discovery.sources.*.driver')` in
 * `ProviderModelSources`, plus one per operator endpoint. A source returns
 * only what the provider says: a value it does not list stays null.
 */
interface ProviderModelSource
{
    /**
     * The provider name routes use (`model_routes.execution_provider`).
     */
    public function provider(): string;

    /**
     * What the dashboard calls it, e.g. "OpenRouter".
     */
    public function label(): string;

    /**
     * The `config/model_discovery.php` driver name, or `endpoint`.
     */
    public function driver(): string;

    /**
     * Whether the platform has what it needs to list this provider (key/url).
     */
    public function isAvailable(): bool;

    /**
     * Values that must never appear in an error, a log line or a response
     * (the key this source sends).
     *
     * @return list<string>
     */
    public function secrets(): array;

    /**
     * @return list<DiscoveredModel>
     *
     * @throws Throwable when the list cannot be read
     */
    public function fetch(): array;
}
