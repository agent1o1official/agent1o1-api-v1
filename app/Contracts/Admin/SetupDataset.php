<?php

declare(strict_types=1);

namespace App\Contracts\Admin;

use App\Enums\Admin\SetupOwnership;

/** One slice of the data the app needs to work, such as its plans, apps or models, that setup:catalog:sync brings up to date with the code. */
interface SetupDataset
{
    /** Get its key, as --only, the status table and setup_syncs name it. */
    public function key(): string;

    /** Get its name for people. */
    public function label(): string;

    /** Get who has the final say over its rows once they exist. */
    public function ownership(): SetupOwnership;

    /** Get its version; raising it makes the next sync apply it again though nothing else changed. */
    public function version(): int;

    /**
     * Get the keys of the datasets that must be synced first.
     *
     * @return list<string>
     */
    public function dependencies(): array;

    /**
     * Get the files whose contents define it; their checksum tells whether it changed since the last sync.
     *
     * @return list<string>
     */
    public function sources(): array;

    /** Get the fewest rows it may have; fewer means it is missing or damaged. */
    public function minimumRows(): int;

    /** Count its rows now. */
    public function rows(): int;

    /**
     * Find mistakes in its definitions, such as a key twice, before anything is written; any stops its sync.
     *
     * @return list<string>
     */
    public function problems(): array;

    /** Write it; this runs in a transaction and must be safe to repeat. */
    public function apply(): void;
}
