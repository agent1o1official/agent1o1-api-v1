<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_get_me', category: 'notion')]
class NotionGetMeNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Get Connected Account';
    }

    public function description(): string
    {
        return 'Gets the bot behind the connection, and the workspace it is in.';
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

            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $bot = $this->get($context, '/users/me', $config);

        return [
            ...$this->shapeUser($bot),
            'workspace_name' => data_get($bot, 'bot.workspace_name'),
            'owner_type' => data_get($bot, 'bot.owner.type'),
        ];
    }
}
