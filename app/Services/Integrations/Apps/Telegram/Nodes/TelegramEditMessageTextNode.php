<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_edit_message_text', category: 'telegram')]
class TelegramEditMessageTextNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Edit Message Text';
    }

    public function description(): string
    {
        return 'Changes the text (and the buttons) of a message the bot sent.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'message_id', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'message_id' => Field::integer('Message id', 'From the Send Message step or a trigger.'),
                'text' => Field::textarea('New text', 'Up to 4096 characters.'),
                'parse_mode' => Field::advanced(Field::select('Format', ['none' => 'Plain text', 'HTML' => 'HTML', 'MarkdownV2' => 'MarkdownV2', 'Markdown' => 'Markdown'], null, 'none')),
                'buttons' => Field::advanced(Field::json('Buttons', 'The buttons to show now, as in Send Message. Leave empty to remove them.', 'array')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $options = $this->sendOptions($config);
        $result = $this->call($context, $config, 'editMessageText', [
            'chat_id' => $chat,
            'message_id' => $this->requiredInt($config, 'message_id', 'The message id'),
            'text' => $this->text($config),
            'parse_mode' => $options['parse_mode'],
            'reply_markup' => $options['reply_markup'] ?? ['inline_keyboard' => []],
        ]);

        return is_array($result) ? $this->shapeMessage(Cast::array($result)) : ['edited' => true, 'chat_id' => $chat, 'message_id' => Cast::int($config['message_id'])];
    }
}
