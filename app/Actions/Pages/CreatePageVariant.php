<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Exceptions\Pages\PageChangeRefused;
use App\Models\Pages\Page;

/** Start version B as a copy of the draft, to test against it from the next publish. */
final readonly class CreatePageVariant
{
    /**
     * Start it.
     *
     * @throws PageChangeRefused
     */
    public function handle(Page $page): Page
    {
        if ($page->variant_content !== null) {
            throw new PageChangeRefused('This page already has a version B.', 409);
        }

        $page->forceFill(['variant_content' => $page->content])->save();

        return $page;
    }
}
