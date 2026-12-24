<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_get_me', category: 'telegram')]
class TelegramGetMeNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Get Bot';
    }

    public function description(): string
    {
        return 'Gets the bot\'s own id, username and what it can do.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $bot = (array) $this->call($context, $config, 'getMe');

        return [
            'id' => $bot['id'] ?? null,
            'username' => $bot['username'] ?? null,
            'name' => $bot['first_name'] ?? null,
            'can_join_groups' => $bot['can_join_groups'] ?? null,
            'can_read_all_group_messages' => $bot['can_read_all_group_messages'] ?? null,
            'supports_inline_queries' => $bot['supports_inline_queries'] ?? null,
            'link' => isset($bot['username']) ? 'https://t.me/'.Cast::string($bot['username']) : null,
        ];
    }
}
