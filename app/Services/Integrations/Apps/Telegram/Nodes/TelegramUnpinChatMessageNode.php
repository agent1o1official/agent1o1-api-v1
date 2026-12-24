<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_unpin_chat_message', category: 'telegram')]
class TelegramUnpinChatMessageNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Unpin Message';
    }

    public function description(): string
    {
        return 'Unpins one message, or the most recent pinned message when none is named.';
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
                'message_id' => Field::integer('Message id', 'Leave empty to unpin the most recent.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);

        $this->call($context, $config, 'unpinChatMessage', ['chat_id' => $chat, 'message_id' => is_numeric($config['message_id'] ?? null) ? Cast::int($config['message_id']) : null]);

        return ['unpinned' => true, 'chat_id' => $chat];
    }
}
