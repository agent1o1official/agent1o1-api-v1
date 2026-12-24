<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'notion_find_database_items', category: 'notion')]
class NotionFindDatabaseItemsNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Find Database Items';
    }

    public function description(): string
    {
        return 'Finds the items of a database whose column has a value.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['database', 'column', 'value'],
            'properties' => [
                ...$this->credentialFields(),
                'database' => Field::dynamic('Database', 'notion.databases', 'Pick a database, or paste its link or id.'),
                'column' => Field::dynamic('Column', 'notion.properties', 'The column to look in.', dependsOn: ['database']),
                'value' => Field::text('Value', 'Text, a number, a choice name, a date, or true/false for a checkbox.'),
                'match' => Field::select('Match', ['equals' => 'Equals', 'contains' => 'Contains'], 'Contains works for text and for choices in a multi-select.', 'equals'),
                'limit' => Field::integer('Limit', 'The most items to return (up to 100).', 25, 1, 100),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $databaseId = $this->id($config, 'database', 'The database');
        $column = Cast::string($config['column']);
        $type = Cast::string(data_get($this->get($context, "/databases/{$databaseId}", $config), ['properties', $column, 'type']));
        $value = Cast::string($config['value']);
        $operator = ($config['match'] ?? 'equals') === 'contains' ? 'contains' : 'equals';

        $condition = match ($type) {
            'title', 'rich_text', 'url', 'email', 'phone_number' => [$type => [$operator => $value]],
            'select', 'status' => [$type => ['equals' => $value]],
            'multi_select' => ['multi_select' => ['contains' => $value]],
            'number' => ['number' => ['equals' => Cast::float($value) + 0]],
            'checkbox' => ['checkbox' => ['equals' => filter_var($value, FILTER_VALIDATE_BOOLEAN)]],
            'date' => ['date' => ['equals' => $value]],
            default => throw new InvalidArgumentException($type === '' ? "Notion: the database has no column named \"{$column}\"." : "Notion: a {$type} column can't be searched here. Use Query Database with a filter."),
        };

        $items = $this->queryDatabase($context, $databaseId, $config, ['property' => $column, ...$condition], [], max(1, min(100, Cast::int($config['limit'] ?? 25))));

        return ['items' => $items, 'count' => count($items), 'first' => $items[0] ?? null];
    }
}
