<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_leave_chat', category: 'telegram')]
class TelegramLeaveChatNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Leave Chat';
    }

    public function description(): string
    {
        return 'Makes the bot leave a group, supergroup or channel.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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

        $this->call($context, $config, 'leaveChat', ['chat_id' => $chat]);

        return ['left' => true, 'chat_id' => $chat];
    }
}
