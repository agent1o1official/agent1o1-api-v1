<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_edit_message_buttons', category: 'telegram')]
class TelegramEditMessageButtonsNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Edit Message Buttons';
    }

    public function description(): string
    {
        return 'Replaces or removes the buttons under a message the bot sent, without touching its text.';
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
                'buttons' => Field::json('Buttons', 'The buttons to show now. Leave empty to remove them.', 'array'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $markup = $this->replyMarkup($config) ?? ['inline_keyboard' => []];

        $this->call($context, $config, 'editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $this->requiredInt($config, 'message_id', 'The message id'), 'reply_markup' => $markup]);

        return ['edited' => true, 'chat_id' => $chat, 'message_id' => Cast::int($config['message_id'])];
    }
}
