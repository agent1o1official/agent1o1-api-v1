<?php

declare(strict_types=1);

namespace App\Concerns;

/**
 * Remember which fields an admin changed by hand, so the setup sync, which refreshes the catalogue from the code, leaves them alone.
 *
 * Needs an admin_edited_fields json column.
 */
trait TracksAdminEdits
{
    /** Cast the list of fields. */
    public function initializeTracksAdminEdits(): void
    {
        $this->mergeCasts(['admin_edited_fields' => 'array']);
    }

    /** Mark the fields about to be saved, that differ from what was stored, as the admin's. */
    public function markDirtyAsAdminEdited(): void
    {
        $edited = array_keys(array_diff_key($this->getDirty(), array_flip(['admin_edited_fields', 'updated_at'])));

        if ($edited !== []) {
            $this->setAttribute('admin_edited_fields', array_values(array_unique([...$this->adminEditedFields(), ...$edited])));
        }
    }

    /**
     * Get the code's values without the fields an admin took over.
     *
     * @param  array<string, mixed>  $values
     *
     * @return array<string, mixed>
     */
    public function withoutAdminEdited(array $values): array
    {
        return array_diff_key($values, array_flip($this->adminEditedFields()));
    }

    /**
     * Get the fields an admin changed.
     *
     * @return list<string>
     */
    public function adminEditedFields(): array
    {
        $fields = $this->getAttribute('admin_edited_fields');

        return is_array($fields) ? array_values(array_filter($fields, is_string(...))) : [];
    }
}
