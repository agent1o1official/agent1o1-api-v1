<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use stdClass;

#[AsNode(type: 'notion_create_database', category: 'notion')]
class NotionCreateDatabaseNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Create Database';
    }

    public function description(): string
    {
        return 'Creates a database inside a page.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['parent_page', 'title'],
            'properties' => [
                ...$this->credentialFields(),
                'parent_page' => Field::dynamic('Parent page', 'notion.pages', 'The page to create it in. Pick one, or paste its link or id.'),
                'title' => Field::text('Title'),
                'properties' => Field::json('Columns (JSON)', 'Notion column definitions, e.g. {"Name": {"title": {}}, "Status": {"select": {}}}. Leave empty for a single Name column.'),
                'is_inline' => Field::boolean('Show inline on the page', default: false),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $properties = $this->jsonField($config, 'properties', 'Columns');

        // A database needs exactly one title column.
        if (collect($properties)->doesntContain(fn (mixed $column): bool => is_array($column) && array_key_exists('title', $column))) {
            $properties = ['Name' => ['title' => new stdClass], ...$properties];
        }

        return $this->shapeDatabase($this->post($context, '/databases', $config, [
            'parent' => ['type' => 'page_id', 'page_id' => $this->id($config, 'parent_page', 'The parent page')],
            'title' => $this->richText(Cast::string($config['title'])),
            'properties' => $properties,
            'is_inline' => (bool) ($config['is_inline'] ?? false),
        ]));
    }
}
