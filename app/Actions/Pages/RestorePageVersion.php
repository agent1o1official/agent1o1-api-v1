<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageVersion;
use App\Services\Pages\PageSchema;
use App\Services\Pages\PageVersions;
use Illuminate\Support\Facades\DB;

/** Put a version back as the draft (and version B's, while the page still tests one), saving the current draft first; nothing goes live until it's published. */
final readonly class RestorePageVersion
{
    /** Create a new action instance. */
    public function __construct(private PageVersions $versions, private PageSchema $schema) {}

    /** Restore it. */
    public function handle(Page $page, PageVersion $version, User $user): Page
    {
        return DB::transaction(function () use ($page, $version, $user): Page {
            $this->versions->snapshot($page, PageVersion::BEFORE_RESTORE, $user, "Before restoring version {$version->number}");
            $page->content = $this->schema->normalize($version->content);

            if ($version->variant_content !== null && $page->variant_content !== null) {
                $page->variant_content = $this->schema->normalize($version->variant_content);
            }

            $page->save();

            return $page;
        });
    }
}
