<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_query_database', category: 'notion')]
class NotionQueryDatabaseNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Query Database';
    }

    public function description(): string
    {
        return 'Lists the items of a database, with an optional filter and order.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['database'],
            'properties' => [
                ...$this->credentialFields(),
                'database' => Field::dynamic('Database', 'notion.databases', 'Pick a database, or paste its link or id.'),
                'filter' => Field::json('Filter (JSON)', 'A Notion filter, e.g. {"property": "Status", "status": {"equals": "Done"}}. Leave empty for every item.'),
                'sorts' => Field::json('Sorts (JSON)', 'A list, e.g. [{"property": "Due", "direction": "ascending"}]. Leave empty for the database order.', 'array'),
                'limit' => Field::integer('Limit', 'The most items to return (up to 500).', 100, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $items = $this->queryDatabase(
            $context,
            $this->id($config, 'database', 'The database'),
            $config,
            $this->jsonField($config, 'filter', 'Filter'),
            Cast::rows($this->jsonField($config, 'sorts', 'Sorts')),
            max(1, min(500, Cast::int($config['limit'] ?? 100))),
        );

        return ['items' => $items, 'count' => count($items)];
    }
}
