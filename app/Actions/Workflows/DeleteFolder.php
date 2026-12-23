<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Workflows\Folder;

/** Delete a folder; what was in it falls back to no folder. */
final readonly class DeleteFolder
{
    /** Delete it. */
    public function handle(Folder $folder): void
    {
        $folder->delete();
    }
}
