<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_pin_chat_message', category: 'telegram')]
class TelegramPinChatMessageNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Pin Message';
    }

    public function description(): string
    {
        return 'Pins a message in a chat the bot is an admin of.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'message_id'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'message_id' => Field::integer('Message id'),
                'silent' => Field::advanced(Field::boolean('Pin silently', 'Do not notify the members.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);

        $this->call($context, $config, 'pinChatMessage', ['chat_id' => $chat, 'message_id' => $this->requiredInt($config, 'message_id', 'The message id'), 'disable_notification' => filter_var($config['silent'] ?? false, FILTER_VALIDATE_BOOLEAN) ?: null]);

        return ['pinned' => true, 'chat_id' => $chat, 'message_id' => Cast::int($config['message_id'])];
    }
}
