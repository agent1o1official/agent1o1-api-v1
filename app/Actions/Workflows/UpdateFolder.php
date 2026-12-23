<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Workflows\Folder;

/** Rename, recolour, move or reorder a folder. */
final readonly class UpdateFolder
{
    /**
     * Save the changes.
     *
     * @param  array{name?: string, color?: ?string, parent_id?: ?string, position?: int}  $changes
     */
    public function handle(Folder $folder, array $changes): Folder
    {
        $folder->update($changes);

        return $folder;
    }
}
