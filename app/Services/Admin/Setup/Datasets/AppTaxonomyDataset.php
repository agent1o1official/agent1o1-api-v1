<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup\Datasets;

use App\Enums\Admin\SetupOwnership;
use App\Models\Integrations\CatalogFunction;
use App\Models\Integrations\CatalogVendor;
use App\Services\Admin\Setup\SetupDatasetBase;
use App\Services\Integrations\Nodes\Cast;

/** The functions and vendors apps are filed under; after that the Super Admin catalogue owns them, so a sync only creates missing ones. */
final class AppTaxonomyDataset extends SetupDatasetBase
{
    /** Get its key. */
    public function key(): string
    {
        return 'app-taxonomy';
    }

    /** Get its name. */
    public function label(): string
    {
        return 'App functions and vendors';
    }

    /** Get who owns its rows. */
    public function ownership(): SetupOwnership
    {
        return SetupOwnership::Admin;
    }

    /** Count its rows. */
    public function rows(): int
    {
        return CatalogFunction::query()->count() + CatalogVendor::query()->count();
    }

    /** Create the functions and vendors that don't exist yet. */
    public function apply(): void
    {
        foreach ($this->entries('functions') as $index => $function) {
            CatalogFunction::query()->firstOrCreate(['slug' => $function['slug']], [...$function, 'sort_order' => $index + 1]);
        }

        foreach ($this->entries('vendors') as $index => $vendor) {
            CatalogVendor::query()->firstOrCreate(['slug' => $vendor['slug']], [...$vendor, 'sort_order' => $index + 1]);
        }
    }

    /**
     * Find functions and vendors listed twice.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return [
            ...array_map(fn (string $slug): string => "App function [{$slug}] appears more than once.", $this->duplicates(array_column($this->entries('functions'), 'slug'))),
            ...array_map(fn (string $slug): string => "App vendor [{$slug}] appears more than once.", $this->duplicates(array_column($this->entries('vendors'), 'slug'))),
        ];
    }

    /**
     * Get the data files it reads.
     *
     * @return list<string>
     */
    protected function dataFiles(): array
    {
        return [$this->setupPath('app-taxonomy.php')];
    }

    /**
     * Get the functions or the vendors, in order.
     *
     * @return list<array<string, mixed>>
     */
    private function entries(string $kind): array
    {
        return Cast::rows(Cast::array(require $this->setupPath('app-taxonomy.php'))[$kind] ?? []);
    }
}
