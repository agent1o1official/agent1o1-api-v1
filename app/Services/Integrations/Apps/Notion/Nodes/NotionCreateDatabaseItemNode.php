<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use stdClass;

#[AsNode(type: 'notion_create_database_item', category: 'notion')]
class NotionCreateDatabaseItemNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Create Database Item';
    }

    public function description(): string
    {
        return 'Adds an item (a row) to a database.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['database'],
            'properties' => [
                ...$this->credentialFields(),
                'database' => Field::dynamic('Database', 'notion.databases', 'Pick a database, or paste its link or id.'),
                'title' => Field::text('Title', 'The value of the database\'s title column.'),
                'values' => Field::keyValue('Column values', 'The column name and the plain value to set. Choices by name, several separated by commas, dates as 2026-03-01.'),
                'properties' => Field::json('Properties (JSON)', 'Notion property values, for column types the plain values above can\'t set (formulas excluded). Merged over the column values.'),
                'content' => Field::textarea('Content', 'Plain text for the body of the item. Every line becomes a paragraph.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $databaseId = $this->id($config, 'database', 'The database');
        $values = Cast::array($config['values'] ?? []);
        $properties = $this->jsonField($config, 'properties', 'Properties');
        $title = trim(Cast::string($config['title'] ?? ''));

        if ($values !== [] || $title !== '') {
            $database = $this->get($context, "/databases/{$databaseId}", $config);

            if ($title !== '') {
                $values[$this->titleColumn($database)] = $title;
            }

            $properties = [...$this->propertiesFromValues($database, $values), ...$properties];
        }

        $blocks = $this->blocksFromText(Cast::string($config['content'] ?? ''), 'paragraph');

        $page = $this->post($context, '/pages', $config, array_filter([
            'parent' => ['database_id' => $databaseId],
            'properties' => $properties === [] ? new stdClass : $properties,
            'children' => $blocks === [] ? null : array_slice($blocks, 0, self::APPEND_LIMIT),
        ], fn (mixed $value): bool => $value !== null));

        $this->appendInChunks($context, Cast::string($page['id']), $config, array_slice($blocks, self::APPEND_LIMIT));

        return $this->shapePage($page);
    }
}
