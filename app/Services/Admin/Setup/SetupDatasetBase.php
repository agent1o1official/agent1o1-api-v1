<?php

declare(strict_types=1);

namespace App\Services\Admin\Setup;

use App\Contracts\Admin\SetupDataset;
use ReflectionClass;

/** Defaults the setup datasets share: their checksum covers their own class file and the data files they read from database/setup. */
abstract class SetupDatasetBase implements SetupDataset
{
    /** Get its version. */
    public function version(): int
    {
        return 1;
    }

    /**
     * Get the keys of the datasets that must be synced first.
     *
     * @return list<string>
     */
    public function dependencies(): array
    {
        return [];
    }

    /** Get the fewest rows it may have. */
    public function minimumRows(): int
    {
        return 1;
    }

    /**
     * Find mistakes in its definitions.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return [];
    }

    /**
     * Get the files whose contents define it.
     *
     * @return list<string>
     */
    public function sources(): array
    {
        return [(string) new ReflectionClass($this)->getFileName(), ...$this->dataFiles()];
    }

    /**
     * Get the data files it reads.
     *
     * @return list<string>
     */
    protected function dataFiles(): array
    {
        return [];
    }

    /**
     * Get the values that appear more than once.
     *
     * @param  array<int, mixed>  $values
     *
     * @return list<string>
     */
    protected function duplicates(array $values): array
    {
        return array_map(strval(...), array_keys(array_filter(array_count_values(array_map(strval(...), array_filter($values, is_scalar(...)))), fn (int $count): bool => $count > 1)));
    }

    /**
     * Get the required fields missing or blank in a row.
     *
     * @param  array<string, mixed>  $row
     * @param  list<string>  $required
     *
     * @return list<string>
     */
    protected function missing(array $row, array $required): array
    {
        return array_values(array_filter($required, fn (string $field): bool => blank($row[$field] ?? null)));
    }

    /** Get the path of a data file. */
    protected function setupPath(string $file): string
    {
        return database_path("setup/{$file}");
    }
}
