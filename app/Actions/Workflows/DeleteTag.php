<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Workflows\Tag;

/** Delete a workspace tag. */
final readonly class DeleteTag
{
    /** Delete it. */
    public function handle(Tag $tag): void
    {
        $tag->delete();
    }
}
