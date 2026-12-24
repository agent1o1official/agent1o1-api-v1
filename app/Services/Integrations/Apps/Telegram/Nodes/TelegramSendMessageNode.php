<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_send_message', category: 'telegram')]
class TelegramSendMessageNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Send Message';
    }

    public function description(): string
    {
        return 'Sends a text message to a chat, group or channel as the bot, with optional formatting, buttons and a reply.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'text' => Field::textarea('Message', 'Up to 4096 characters.'),
                'disable_link_preview' => Field::advanced(Field::boolean('Disable link preview', 'Do not show a preview of the first link.')),
                ...$this->sendFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);

        $message = $this->call($context, $config, 'sendMessage', [
            'chat_id' => $chat,
            'text' => $this->text($config),
            'link_preview_options' => filter_var($config['disable_link_preview'] ?? false, FILTER_VALIDATE_BOOLEAN) ? ['is_disabled' => true] : null,
            ...$this->sendOptions($config),
        ]);

        return $this->shapeMessage(Cast::array($message));
    }
}
