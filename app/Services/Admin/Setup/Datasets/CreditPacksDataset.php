<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup\Datasets;

use App\Enums\Admin\SetupOwnership;
use App\Models\Billing\CreditPackDefinition;
use App\Services\Admin\Setup\SetupDatasetBase;
use App\Services\Integrations\Nodes\Cast;

/** The credit packs on sale; after that the Super Admin pricing manager owns them, so a sync only creates missing ones. */
final class CreditPacksDataset extends SetupDatasetBase
{
    /** Get its key. */
    public function key(): string
    {
        return 'credit-packs';
    }

    /** Get its name. */
    public function label(): string
    {
        return 'Credit packs';
    }

    /** Get who owns its rows. */
    public function ownership(): SetupOwnership
    {
        return SetupOwnership::Admin;
    }

    /** Count its rows. */
    public function rows(): int
    {
        return CreditPackDefinition::query()->count();
    }

    /** Create the packs that don't exist yet. */
    public function apply(): void
    {
        foreach ($this->packs() as $sortOrder => $pack) {
            CreditPackDefinition::query()->firstOrCreate(['key' => $pack['key']], [...$pack, 'sort_order' => $sortOrder]);
        }
    }

    /**
     * Find mistakes in the packs.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return array_map(fn (string $key): string => "Credit pack [{$key}] appears more than once.", $this->duplicates(array_column($this->packs(), 'key')));
    }

    /**
     * Get the data files it reads.
     *
     * @return list<string>
     */
    protected function dataFiles(): array
    {
        return [$this->setupPath('credit-packs.php')];
    }

    /**
     * Get the packs.
     *
     * @return list<array<string, mixed>>
     */
    private function packs(): array
    {
        return Cast::rows(require $this->setupPath('credit-packs.php'));
    }
}
