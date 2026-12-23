<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Models\Templates\TemplateCollection;

/** Put a collection's templates in a given order. */
final readonly class ReorderTemplateCollection
{
    /**
     * Reorder them.
     *
     * @param  list<string>  $itemIds
     */
    public function handle(TemplateCollection $collection, array $itemIds): void
    {
        foreach ($itemIds as $position => $id) {
            $collection->items()->whereKey($id)->update(['position' => $position]);
        }
    }
}
