<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Exceptions\Templates\TemplateAlreadyInCollection;
use App\Models\Templates\Template;
use App\Models\Templates\TemplateCollection;
use App\Models\Templates\TemplateCollectionItem;
use App\Services\Integrations\Nodes\Cast;

/** Add a template to a collection, at the end. */
final readonly class AddTemplateToCollection
{
    /**
     * Add it.
     *
     * @throws TemplateAlreadyInCollection
     */
    public function handle(TemplateCollection $collection, Template $template): TemplateCollectionItem
    {
        throw_if($collection->items()->where('template_id', $template->id)->exists(), TemplateAlreadyInCollection::class);

        return $collection->items()->create(['template_id' => $template->id, 'position' => Cast::int($collection->items()->max('position')) + 1]);
    }
}
