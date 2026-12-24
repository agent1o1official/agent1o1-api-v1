<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Exceptions\Pages\PageChangeRefused;
use App\Models\Pages\Page;

/** End a page's A/B test with B the winner: B's draft becomes the page's draft, to publish. */
final readonly class PromotePageVariant
{
    /**
     * Promote it.
     *
     * @throws PageChangeRefused
     */
    public function handle(Page $page): Page
    {
        if ($page->variant_content === null) {
            throw new PageChangeRefused('This page has no version B.', 409);
        }

        $page->forceFill(['content' => $page->variant_content, 'variant_content' => null, 'published_variant_content' => null])->save();

        return $page;
    }
}
