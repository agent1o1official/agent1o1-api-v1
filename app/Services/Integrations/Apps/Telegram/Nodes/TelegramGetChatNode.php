<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_get_chat', category: 'telegram')]
class TelegramGetChatNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Get Chat';
    }

    public function description(): string
    {
        return 'Gets a chat\'s title, kind, description, member count and pinned message.';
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
        $info = (array) $this->call($context, $config, 'getChat', ['chat_id' => $chat]);

        return [
            'chat_id' => $info['id'] ?? $chat,
            'type' => $info['type'] ?? null,
            'title' => $info['title'] ?? (trim(Cast::string($info['first_name'] ?? '').' '.Cast::string($info['last_name'] ?? '')) ?: null),
            'username' => $info['username'] ?? null,
            'description' => $info['description'] ?? $info['bio'] ?? null,
            'invite_link' => $info['invite_link'] ?? null,
            'is_forum' => $info['is_forum'] ?? false,
            'pinned_message_id' => data_get($info, 'pinned_message.message_id'),
            'slow_mode_delay' => $info['slow_mode_delay'] ?? null,
            'linked_chat_id' => $info['linked_chat_id'] ?? null,
        ];
    }
}
