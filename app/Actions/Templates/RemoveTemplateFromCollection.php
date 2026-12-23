<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Models\Templates\TemplateCollectionItem;

/** Take a template out of a collection; the template stays. */
final readonly class RemoveTemplateFromCollection
{
    /** Take it out. */
    public function handle(TemplateCollectionItem $item): void
    {
        $item->delete();
    }
}
