<?php

declare(strict_types=1);

namespace App\Actions\Templates;

use App\Models\Templates\TemplateCollection;

/** Delete a collection of templates; its templates stay. */
final readonly class DeleteTemplateCollection
{
    /** Delete it. */
    public function handle(TemplateCollection $collection): void
    {
        $collection->delete();
    }
}
