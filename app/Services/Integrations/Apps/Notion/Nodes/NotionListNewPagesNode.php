<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_list_new_pages', category: 'notion')]
class NotionListNewPagesNode extends AbstractNotionNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'Notion: List New Pages';
    }

    public function description(): string
    {
        return 'Lists pages the connection can see that were made lately, newest first.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                ...$this->credentialFields(),
                'query' => Field::text('Only titles containing', 'Leave empty for every page the connection can see.'),
                'include_database_items' => Field::boolean('Include database items', 'Also take the items of databases, not only standalone pages.', false),
                'limit' => Field::advanced(Field::integer('Limit', 'The most pages to read (up to 100).', 25, 1, 100)),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $pages = $this->searchObjects($context, $config, 'page', trim(Cast::string($config['query'] ?? '')), 'descending', max(1, min(100, Cast::int($config['limit'] ?? 25))));

        return ['pages' => $pages];
    }

    /**
     * Where the item list sits in execute()'s output.
     */
    protected function triggerItemsPath(): ?string
    {
        return 'pages';
    }

    /**
     * Pages made in the last day. Notion cannot sort by creation, so a page
     * that was merely edited after a long time must not look new.
     */
    public function triggerItems(array $output, array $config): array
    {
        $pages = Cast::rows($output['pages'] ?? []);

        if (! ($config['include_database_items'] ?? false)) {
            $pages = array_values(array_filter($pages, fn (array $page): bool => ($page['parent_type'] ?? null) !== 'database_id'));
        }

        return $this->createdSince($pages, 86400);
    }

    /**
     * Read the widest page, so a burst between two polls isn't cut off.
     */
    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'limit' => 100];
    }

    /**
     * The name shown in Triggers & Events.
     */
    public function triggerName(): string
    {
        return 'Notion: New page';
    }

    /**
     * The description shown in Triggers & Events.
     */
    public function triggerDescription(): string
    {
        return 'Starts the flow when a page is created in what you shared with the connection.';
    }

    /**
     * The default minutes between polls when used as a trigger.
     */
    public function triggerPollMinutes(): int
    {
        return 5;
    }

    /**
     * Newest first, so a poll sees the latest items.
     */
    public function triggerListsNewestFirst(): bool
    {
        return true;
    }
}
