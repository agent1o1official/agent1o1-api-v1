<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Exceptions\Pages\PageChangeRefused;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageGeneration;
use App\Models\Pages\PageVersion;
use App\Services\Pages\PageSchema;
use App\Services\Pages\PageVersions;
use Illuminate\Support\Facades\DB;

/** Put an AI design into the draft it was made for, saving the old draft as a version first. */
final readonly class ApplyPageGeneration
{
    /** Create a new action instance. */
    public function __construct(private PageVersions $versions, private PageSchema $schema) {}

    /**
     * Apply it, once: two applies of the same design at once put it in only once.
     *
     * @throws PageChangeRefused
     */
    public function handle(PageGeneration $generation, User $user): Page
    {
        if ($generation->status !== PageGeneration::COMPLETED || $generation->content === null) {
            throw new PageChangeRefused('This design isn\'t ready.', 409);
        }

        $page = $generation->page;

        if ($generation->variant === 'b' && $page->variant_content === null) {
            throw new PageChangeRefused('This page no longer has a version B.', 409);
        }

        return DB::transaction(function () use ($generation, $page, $user): Page {
            if (PageGeneration::query()->whereKey($generation->id)->whereNull('applied_at')->update(['applied_at' => now(), 'updated_at' => now()]) !== 1) {
                throw new PageChangeRefused('This design was already applied.', 409);
            }

            $this->versions->snapshot($page, PageVersion::BEFORE_GENERATION, $user, 'Before AI design');
            $content = $this->schema->normalize($generation->content ?? []);

            if ($generation->variant === 'b') {
                $page->variant_content = $content;
            } else {
                $page->content = $content;
            }

            $page->save();
            $generation->refresh();

            return $page;
        });
    }
}
