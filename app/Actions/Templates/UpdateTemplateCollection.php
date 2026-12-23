<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Models\Templates\TemplateCollection;

/** Rename or re-describe a collection of templates. */
final readonly class UpdateTemplateCollection
{
    /**
     * Save the changes; a blank name keeps the one it has.
     *
     * @param  array{name?: ?string, description?: ?string, category?: ?string, icon?: ?string, color?: ?string}  $changes
     */
    public function handle(TemplateCollection $collection, array $changes): TemplateCollection
    {
        $collection->update(array_filter($changes, fn (mixed $value, string $key): bool => $key !== 'name' || filled($value), ARRAY_FILTER_USE_BOTH));

        return $collection;
    }
}
