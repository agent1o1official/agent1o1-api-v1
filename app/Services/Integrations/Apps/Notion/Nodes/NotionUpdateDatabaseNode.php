<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'notion_update_database', category: 'notion')]
class NotionUpdateDatabaseNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Update Database';
    }

    public function description(): string
    {
        return 'Renames a database, changes its description, or adds, renames and removes columns.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['database'],
            'properties' => [
                ...$this->credentialFields(),
                'database' => Field::dynamic('Database', 'notion.databases', 'Pick a database, or paste its link or id.'),
                'title' => Field::text('Title', 'A new title. Leave empty to keep it.'),
                'description' => Field::textarea('Description', 'A new description. Leave empty to keep it.'),
                'properties' => Field::json('Columns (JSON)', 'Columns to add or change, e.g. {"Priority": {"select": {}}}; set a column to null to remove it, or give {"name": "New name"} to rename it.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $properties = $this->jsonField($config, 'properties', 'Columns');
        $title = trim(Cast::string($config['title'] ?? ''));
        $description = trim(Cast::string($config['description'] ?? ''));

        if ($properties === [] && $title === '' && $description === '') {
            throw new InvalidArgumentException('Notion: give a title, a description or columns to change.');
        }

        return $this->shapeDatabase($this->patch($context, '/databases/'.$this->id($config, 'database', 'The database'), $config, array_filter([
            'title' => $title === '' ? null : $this->richText($title),
            'description' => $description === '' ? null : $this->richText($description),
            'properties' => $properties === [] ? null : $properties,
        ], fn (mixed $value): bool => $value !== null)));
    }
}
