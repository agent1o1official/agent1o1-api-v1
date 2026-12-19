<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_get_chat_member_count', category: 'telegram')]
class TelegramGetChatMemberCountNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Get Member Count';
    }

    public function description(): string
    {
        return 'Counts the members of a group or channel.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);

        return ['chat_id' => $chat, 'count' => Cast::int($this->call($context, $config, 'getChatMemberCount', ['chat_id' => $chat]))];
    }
}
