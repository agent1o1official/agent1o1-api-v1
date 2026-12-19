<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_list_users', category: 'notion')]
class NotionListUsersNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: List Users';
    }

    public function description(): string
    {
        return 'Lists the people and bots in the workspace.';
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
                'include_bots' => Field::boolean('Include bots', default: false),
                'limit' => Field::integer('Limit', 'The most users to return (up to 500).', 100, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $users = array_values(array_filter(
            array_map($this->shapeUser(...), $this->list($context, 'get', '/users', $config, [], max(1, min(500, Cast::int($config['limit'] ?? 100))))),
            fn (array $user): bool => ($config['include_bots'] ?? false) || $user['type'] === 'person',
        ));

        return ['users' => $users, 'count' => count($users)];
    }
}
