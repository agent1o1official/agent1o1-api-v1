<?php

declare(strict_types=1);

namespace App\Data\Admin;

use App\Enums\Admin\SetupSyncStatus;

/** What a sync did with one setup dataset, and its rows before and after. */
final readonly class SetupSyncResult
{
    /** Create a new result. */
    public function __construct(
        public string $dataset,
        public SetupSyncStatus $status,
        public int $rowsBefore = 0,
        public int $rowsAfter = 0,
        public ?string $message = null,
    ) {}
}
