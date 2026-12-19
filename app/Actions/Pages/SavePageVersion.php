<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageVersion;
use App\Services\Pages\PageVersions;

/** Save a page's drafts as a version someone chose to keep, with an optional label. */
final readonly class SavePageVersion
{
    /** Create a new action instance. */
    public function __construct(private PageVersions $versions) {}

    /** Save it. */
    public function handle(Page $page, User $user, ?string $label = null): PageVersion
    {
        return $this->versions->snapshot($page, PageVersion::SAVED, $user, $label);
    }
}
