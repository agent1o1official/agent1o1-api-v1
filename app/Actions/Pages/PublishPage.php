<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Pages\PageChangeRefused;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageVersion;
use App\Services\Pages\PageSchema;
use App\Services\Pages\PageVersions;

/** Make a page's drafts live (version B too, which starts or updates the A/B test), once nothing blocks them. */
final readonly class PublishPage
{
    /** Create a new action instance. */
    public function __construct(private PageSchema $schema, private PageVersions $versions, private RecordAuditEvent $audit) {}

    /**
     * Publish it.
     *
     * @throws PageChangeRefused
     */
    public function handle(Page $page, User $publisher): Page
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
