<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup\Datasets;

use App\Enums\Admin\SetupOwnership;
use App\Enums\Ai\ModelPriceSource;
use App\Enums\Ai\ModelPriceStatus;
use App\Models\Ai\ModelPrice;
use App\Services\Admin\Setup\SetupDatasetBase;
use App\Services\Integrations\Nodes\Cast;

/** The starting model prices, each with its first version; a price already there is the admin's and is never changed. */
final class ModelPricesDataset extends SetupDatasetBase
{
    /** Get its key. */
    public function key(): string
    {
        return 'model-prices';
    }

    /** Get its name. */
    public function label(): string
    {
        return 'Model prices';
    }

    /** Get who owns its rows. */
    public function ownership(): SetupOwnership
    {
        return SetupOwnership::Admin;
    }

    /**
     * Get the keys of the datasets that must be synced first.
     *
     * @return list<string>
     */
    public function dependencies(): array
    {
        return ['model-catalog'];
    }

    /** Count its rows. */
    public function rows(): int
    {
        return ModelPrice::query()->count();
    }

    /** Create the prices that don't exist yet. */
    public function apply(): void
    {
        foreach ($this->prices() as $key => $rates) {
            [$provider, $model] = explode(':', $key, 2);
            $price = ModelPrice::query()->firstOrCreate(['provider' => $provider, 'model_id' => $model], ['input_per_mtok' => $rates['input'], 'output_per_mtok' => $rates['output'], 'source' => ModelPriceSource::Estimate, 'status' => ModelPriceStatus::Unverified]);

            if ($price->wasRecentlyCreated) {
                $price->versions()->create(['provider' => $provider, 'model_id' => $model, 'version' => 1, 'input_per_mtok' => $rates['input'], 'output_per_mtok' => $rates['output'], 'status' => ModelPriceStatus::Unverified, 'source' => ModelPriceSource::Estimate, 'effective_from' => now()]);
            }
        }
    }

    /**
     * Find prices not named provider:model.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return array_values(array_map(fn (string $key): string => "Price [{$key}] is not named provider:model.", array_filter(array_keys($this->prices()), fn (string $key): bool => ! str_contains($key, ':'))));
    }

    /**
     * Get the data files it reads.
     *
     * @return list<string>
     */
    protected function dataFiles(): array
    {
        return [$this->setupPath('model-prices.php')];
    }

    /**
     * Get the prices.
     *
     * @return array<string, array{input: float, output: float}>
     */
    private function prices(): array
    {
        $prices = [];

        foreach (Cast::array(require $this->setupPath('model-prices.php')) as $key => $rates) {
            $rates = Cast::array($rates);
            $prices[(string) $key] = ['input' => Cast::float($rates['input'] ?? 0), 'output' => Cast::float($rates['output'] ?? 0)];
        }

        return $prices;
    }
}
