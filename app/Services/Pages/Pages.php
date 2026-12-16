<?php

declare(strict_types=1);

namespace App\Services\Pages;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Billing\Feature;
use App\Enums\Billing\PlanLimit;
use App\Enums\Pages\PageAccess;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Billing\FeatureNotAvailable;
use App\Exceptions\Pages\PageChangeRefused;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageVersion;
use App\Models\Workflows\Workflow;
use App\Services\Billing\PlanLimits;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;

/**
 * Authoring pages: making one for a Playbook, saving its draft, publishing it, running an A/B version, and deciding who can open it.
 *
 * Sharing outside the workspace needs the public pages feature, and a page
 * behind a password needs one set. Publishing copies the draft over the live
 * page only when PageSchema finds no errors.
 */
final readonly class Pages
{
    public function __construct(
        private PageSchema $schema,
        private PlanLimits $limits,
        private RecordAuditEvent $audit,
        private PageVersions $versions,
    ) {}

    /**
     * Make a page for a Playbook, from a starter layout or from content given (such as a template's).
     *
     * @param  ?array<string, mixed>  $content
     */
    public function create(Workflow $workflow, User $creator, ?string $name = null, ?string $description = null, ?array $content = null): Page
    {
        $this->limits->assertCanCreate($workflow->workspace, PlanLimit::Pages);
        $name = filled($name) ? $name : $workflow->name;

        return Page::query()->create([
            'workspace_id' => $workflow->workspace_id,
            'workflow_id' => $workflow->id,
            'created_by' => $creator->id,
            'name' => $name,
            'description' => $description,
            'content' => $content === null ? $this->schema->starter($workflow, $name) : $this->schema->fromTemplate($content, $workflow, $name),
        ]);
    }

    /** Copy a page's draft layout; sharing, history and version B stay behind. */
    public function duplicate(Page $page, User $creator): Page
    {
        $this->limits->assertCanCreate($page->workspace, PlanLimit::Pages);

        return Page::query()->create([
            'workspace_id' => $page->workspace_id,
            'workflow_id' => $page->workflow_id,
            'created_by' => $creator->id,
            'name' => "{$page->name} (copy)",
            'description' => $page->description,
            'content' => $page->content,
        ]);
    }

    /**
     * Copy a page's draft layout onto a Playbook, in this workspace or another, binding its fields and outputs to that Playbook; sharing, history and version B stay behind.
     */
    public function copyTo(Page $page, Workflow $workflow, User $creator, ?string $name = null): Page
    {
        $this->limits->assertCanCreate($workflow->workspace, PlanLimit::Pages);

        return Page::query()->create([
            'workspace_id' => $workflow->workspace_id,
            'workflow_id' => $workflow->id,
            'created_by' => $creator->id,
            'name' => filled($name) ? $name : $page->name,
            'description' => $page->description,
            'content' => $this->schema->bindToWorkflow($page->content, $workflow),
        ]);
    }

    /**
     * Apply whichever editable settings the changes hold; a draft saved against an older revision is refused, so no one's edits are lost.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws PageChangeRefused
     * @throws FeatureNotAvailable
     */
    public function update(Page $page, array $changes): Page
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
     * Make the drafts live (version B too, which starts or updates the A/B test), once nothing blocks them.
     *
     * @throws PageChangeRefused
     */
    public function publish(Page $page, User $publisher): Page
    {
        $workflow = $page->workflow;
        $problems = [
            ...$this->errors($this->schema->issues($page->content, $workflow)),
            ...array_map(fn (string $problem): string => "Version B: {$problem}", $page->variant_content === null ? [] : $this->errors($this->schema->issues($page->variant_content, $workflow))),
        ];

        if ($problems !== []) {
            throw new PageChangeRefused('This page isn\'t ready to publish.', 422, $problems);
        }

        $page->forceFill(['published_content' => $page->content, 'published_variant_content' => $page->variant_content, 'published_at' => now(), 'published_by' => $publisher->id])->save();
        $this->versions->snapshot($page, PageVersion::PUBLISHED, $publisher, content: $page->content, variantContent: $page->variant_content);
        $this->audit->handle($page->workspace, AuditAction::PagePublished, $page, ['name' => $page->name]);

        return $page;
    }

    /** Take the page offline; its draft stays. */
    public function unpublish(Page $page): Page
    {
        $page->forceFill(['published_content' => null, 'published_variant_content' => null, 'published_at' => null])->save();
        $this->audit->handle($page->workspace, AuditAction::PageUnpublished, $page, ['name' => $page->name]);

        return $page;
    }

    /** Give the page a new link, breaking the old one. */
    public function rotateLink(Page $page): Page
    {
        $page->forceFill(['public_token' => Page::newToken()])->save();
        $this->audit->handle($page->workspace, AuditAction::PageLinkRotated, $page, ['name' => $page->name]);

        return $page;
    }

    /**
     * Start version B as a copy of the draft, to test against it from the next publish.
     *
     * @throws PageChangeRefused
     */
    public function createVariant(Page $page): Page
    {
        if ($page->variant_content !== null) {
            throw new PageChangeRefused('This page already has a version B.', 409);
        }

        $page->forceFill(['variant_content' => $page->content])->save();

        return $page;
    }

    /** End the test and drop version B. */
    public function removeVariant(Page $page): Page
    {
        $page->forceFill(['variant_content' => null, 'published_variant_content' => null])->save();

        return $page;
    }

    /**
     * End the test with B the winner: B's draft becomes the page's draft, to publish.
     *
     * @throws PageChangeRefused
     */
    public function promoteVariant(Page $page): Page
    {
        if ($page->variant_content === null) {
            throw new PageChangeRefused('This page has no version B.', 409);
        }

        $page->forceFill(['content' => $page->variant_content, 'variant_content' => null, 'published_variant_content' => null])->save();

        return $page;
    }

    /** Delete the page, recording it. */
    public function delete(Page $page): void
    {
        DB::transaction(function () use ($page): void {
            $this->audit->handle($page->workspace, AuditAction::PageDeleted, $page, ['name' => $page->name]);
            $page->delete();
        });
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

    /**
     * Get the messages of the errors among a page's issues.
     *
     * @param  array<int, array{severity: 'error'|'warning', code: string, message: string, block_id: ?string}>  $issues
     *
     * @return list<string>
     */
    private function errors(array $issues): array
    {
        return array_values(array_map(fn (array $issue): string => $issue['message'], array_filter($issues, fn (array $issue): bool => $issue['severity'] === 'error')));
    }
}
