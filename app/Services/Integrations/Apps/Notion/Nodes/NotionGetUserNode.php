<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_get_user', category: 'notion')]
class NotionGetUserNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Get User';
    }

    public function description(): string
    {
        return 'Gets one person or bot by id.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['user'],
            'properties' => [
                ...$this->credentialFields(),
                'user' => Field::dynamic('User', 'notion.users', 'Pick someone, or enter their id.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeUser($this->get($context, '/users/'.$this->id($config, 'user', 'The user'), $config));
    }
}
