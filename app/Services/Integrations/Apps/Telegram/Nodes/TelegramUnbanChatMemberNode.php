<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_unban_chat_member', category: 'telegram')]
class TelegramUnbanChatMemberNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Unban Member';
    }

    public function description(): string
    {
        return 'Lets a banned person join the chat again.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'user_id'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'user_id' => Field::integer('Person id'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $user = $this->requiredInt($config, 'user_id', 'The person id');

        // Without this a person who is in the chat would be removed by being "unbanned".
        $this->call($context, $config, 'unbanChatMember', ['chat_id' => $chat, 'user_id' => $user, 'only_if_banned' => true]);

        return ['unbanned' => true, 'chat_id' => $chat, 'user_id' => $user];
    }
}
