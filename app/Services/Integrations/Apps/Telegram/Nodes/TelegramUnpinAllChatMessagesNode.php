<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_unpin_all_chat_messages', category: 'telegram')]
class TelegramUnpinAllChatMessagesNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Unpin All Messages';
    }

    public function description(): string
    {
        return 'Unpins every pinned message in a chat.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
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

        $this->call($context, $config, 'unpinAllChatMessages', ['chat_id' => $chat]);

        return ['unpinned' => true, 'chat_id' => $chat];
    }
}
