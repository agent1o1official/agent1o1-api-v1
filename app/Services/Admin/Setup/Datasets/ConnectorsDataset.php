<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup\Datasets;

use App\Enums\Admin\SetupOwnership;
use App\Models\Integrations\Connector;
use App\Services\Admin\Setup\SetupDatasetBase;
use App\Services\Integrations\Nodes\Cast;

/** The apps members connect; the code's, except the fields an admin changed in the catalogue, such as switching one off. */
final class ConnectorsDataset extends SetupDatasetBase
{
    /** Get its key. */
    public function key(): string
    {
        return 'connectors';
    }

    /** Get its name. */
    public function label(): string
    {
        return 'Connectors';
    }

    /** Get who owns its rows. */
    public function ownership(): SetupOwnership
    {
        return SetupOwnership::Shared;
    }

    /**
     * Get the keys of the datasets that must be synced first.
     *
     * @return list<string>
     */
    public function dependencies(): array
    {
        return ['app-node-categories'];
    }

    /** Count its rows. */
    public function rows(): int
    {
        return Connector::query()->count();
    }

    /** Write the connectors, leaving what an admin changed. */
    public function apply(): void
    {
        foreach ($this->connectors() as $connector) {
            $row = Connector::query()->firstOrNew(['key' => $connector['key']]);
            $row->fill($row->exists ? $row->withoutAdminEdited($connector) : $connector)->save();
        }
    }

    /**
     * Find connectors listed twice or without a name.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $connectors = $this->connectors();
        $problems = array_map(fn (string $key): string => "Connector [{$key}] appears more than once.", $this->duplicates(array_column($connectors, 'key')));

        foreach ($connectors as $connector) {
            foreach ($this->missing($connector, ['key', 'name', 'auth_type']) as $field) {
                $problems[] = 'Connector ['.Cast::string($connector['key'] ?? '?')."] has no {$field}.";
            }
        }

        return $problems;
    }

    /**
     * Get the data files it reads.
     *
     * @return list<string>
     */
    protected function dataFiles(): array
    {
        return [$this->setupPath('connectors.php')];
    }

    /**
     * Get the connectors.
     *
     * @return list<array<string, mixed>>
     */
    private function connectors(): array
    {
        return Cast::rows(require $this->setupPath('connectors.php'));
    }
}
