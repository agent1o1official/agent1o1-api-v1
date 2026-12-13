<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageVersion;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;

/** A page's version history: numbered per page, the newest KEEP kept; a restore saves the draft first, so it can be undone. */
final readonly class PageVersions
{
    public const int KEEP = 100;

    public function __construct(private PageSchema $schema) {}

    /**
     * Save the page's drafts, or the content given, as the next version.
     *
     * @param  ?array<string, mixed>  $content
     * @param  ?array<string, mixed>  $variantContent
     */
    public function snapshot(Page $page, string $kind, ?User $user, ?string $label = null, ?array $content = null, ?array $variantContent = null): PageVersion
    {
        return DB::transaction(function () use ($page, $kind, $user, $label, $content, $variantContent): PageVersion {
            Page::query()->whereKey($page->id)->lockForUpdate()->first();
            $last = Cast::int(PageVersion::query()->where('page_id', $page->id)->max('number'));

            $version = $page->versions()->create([
                'number' => $last + 1,
                'kind' => $kind,
                'label' => filled($label) ? trim($label) : null,
                'content' => $content ?? $page->content,
                'variant_content' => $content === null ? $page->variant_content : $variantContent,
                'created_by' => $user?->id,
                'created_at' => now(),
            ]);

            $page->versions()->where('number', '<=', $last + 1 - self::KEEP)->delete();

            return $version;
        });
    }

    /** Put a version back as the draft (and version B's, while the page still tests one); nothing goes live until it's published. */
    public function restore(Page $page, PageVersion $version, User $user): Page
    {
        return DB::transaction(function () use ($page, $version, $user): Page {
            $this->snapshot($page, PageVersion::BEFORE_RESTORE, $user, "Before restoring version {$version->number}");
            $page->content = $this->schema->normalize($version->content);

            if ($version->variant_content !== null && $page->variant_content !== null) {
                $page->variant_content = $this->schema->normalize($version->variant_content);
            }

            $page->save();

            return $page;
        });
    }
}
