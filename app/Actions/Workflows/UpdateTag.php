<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Workflows\Tag;

/** Rename or recolour a tag. */
final readonly class UpdateTag
{
    /**
     * Save the changes.
     *
     * @param  array{name?: string, color?: ?string}  $changes
     */
    public function handle(Tag $tag, array $changes): Tag
    {
        $tag->update($changes);

        return $tag;
    }
}
