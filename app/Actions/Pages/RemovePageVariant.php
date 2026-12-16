<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Models\Pages\Page;

/** End a page's A/B test and drop version B. */
final readonly class RemovePageVariant
{
    /** Drop it. */
    public function handle(Page $page): Page
    {
        $page->forceFill(['variant_content' => null, 'published_variant_content' => null])->save();

        return $page;
    }
}
