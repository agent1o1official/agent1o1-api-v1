<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_get_database', category: 'notion')]
class NotionGetDatabaseNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Get Database';
    }

    public function description(): string
    {
        return 'Gets a database with its columns and their choices.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeDatabase($this->get($context, '/databases/'.$this->id($config, 'database', 'The database'), $config));
    }
}
