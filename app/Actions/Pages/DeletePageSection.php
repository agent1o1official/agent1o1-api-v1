<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Models\Pages\PageSection;

/** Delete a saved section; pages that used it keep their own copy. */
final readonly class DeletePageSection
{
    /** Delete it. */
    public function handle(PageSection $section): void
    {
        $section->delete();
    }
}
