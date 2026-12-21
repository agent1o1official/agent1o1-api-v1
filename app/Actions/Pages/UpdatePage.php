<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Billing\Feature;
use App\Enums\Pages\PageAccess;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Billing\FeatureNotAvailable;
use App\Exceptions\Pages\PageChangeRefused;
use App\Models\Pages\Page;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Pages\PageSchema;
use Illuminate\Support\Facades\DB;

/** Change a page's settings and drafts; a draft saved against an older revision is refused, so no one's edits are lost. */
final readonly class UpdatePage
{
    /** Create a new action instance. */
    public function __construct(private PageSchema $schema, private RecordAuditEvent $audit) {}

    /**
     * Apply whichever editable settings the changes hold.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws PageChangeRefused
     * @throws FeatureNotAvailable
     */
    public function handle(Page $page, array $changes): Page
    {
        return DB::transaction(function () use ($page, $changes): Page {
            Page::query()->whereKey($page->id)->lockForUpdate()->firstOrFail();

            return $this->save($page->refresh(), $changes);
        });
    }

    /**
     * Apply the changes to the page as it stands under the lock.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws PageChangeRefused
     */
    private function save(Page $page, array $changes): Page
    {
        $accessBefore = $page->access;

        if (array_key_exists('name', $changes)) {
            $page->name = Cast::string($changes['name']);
        }

        if (array_key_exists('description', $changes)) {
            $page->description = filled($changes['description']) ? Cast::string($changes['description']) : null;
        }

        if (array_key_exists('max_runs_per_day', $changes)) {
            $page->max_runs_per_day = $changes['max_runs_per_day'] === null ? null : Cast::int($changes['max_runs_per_day']);
        }

        foreach (['is_enabled', 'hide_from_search'] as $flag) {
            if (array_key_exists($flag, $changes)) {
                $page->{$flag} = (bool) $changes[$flag];
            }
        }

        foreach (['share_title', 'share_description', 'share_image_url'] as $key) {
            if (array_key_exists($key, $changes)) {
                $page->{$key} = filled($changes[$key]) ? trim(Cast::string($changes[$key])) : null;
            }
        }

        $this->applyDrafts($page, $changes);

        if (array_key_exists('workflow_id', $changes)) {
            $page->workflow_id = Cast::string($changes['workflow_id']);
        }

        if (filled($changes['password'] ?? null)) {
            $page->password = Cast::string($changes['password']);
            $page->public_token = Page::newToken();
        }

        if (array_key_exists('access', $changes)) {
            $this->changeAccess($page, PageAccess::from(Cast::string($changes['access'])));
        }

        $page->save();

        if ($page->access !== $accessBefore) {
            $this->audit->handle($page->workspace, AuditAction::PageAccessChanged, $page, ['from' => $accessBefore->value, 'to' => $page->access->value]);
        }

        return $page;
    }

    /**
     * Put the drafts in, refusing a save made against an older revision.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws PageChangeRefused
     */
    private function applyDrafts(Page $page, array $changes): void
    {
        $savesDraft = array_key_exists('content', $changes) || array_key_exists('variant_content', $changes);

        if ($savesDraft && isset($changes['base_revision']) && Cast::int($changes['base_revision']) !== $page->draft_revision) {
            throw new PageChangeRefused('This page was changed somewhere else since you opened it.', 409);
        }

        if (array_key_exists('content', $changes)) {
            $page->content = $this->schema->normalize(Cast::array($changes['content']));
        }

        if (array_key_exists('variant_content', $changes)) {
            if ($page->variant_content === null) {
                throw new PageChangeRefused('This page has no version B. Create one first.', 409);
            }

            $page->variant_content = $this->schema->normalize(Cast::array($changes['variant_content']));
        }

        if (array_key_exists('variant_split', $changes)) {
            $page->variant_split = max(1, min(99, Cast::int($changes['variant_split'])));
        }
    }

    /**
     * Change who can open the page.
     *
     * @throws FeatureNotAvailable
     * @throws PageChangeRefused
     */
    private function changeAccess(Page $page, PageAccess $access): void
    {
        if ($access->isPublic() && ! ($page->workspace->currentPlan()?->hasFeature(Feature::PublicPages) ?? false)) {
            throw new FeatureNotAvailable(Feature::PublicPages);
        }

        if ($access === PageAccess::Password && $page->password === null) {
            throw new PageChangeRefused('Set a password for this page first.');
        }

        $page->access = $access;

        if ($access !== PageAccess::Password) {
            $page->password = null;
        }
    }
}
