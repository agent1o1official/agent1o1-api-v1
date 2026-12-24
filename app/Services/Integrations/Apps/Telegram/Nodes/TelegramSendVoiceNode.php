<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_send_voice', category: 'telegram')]
class TelegramSendVoiceNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Send Voice Message';
    }

    public function description(): string
    {
        return 'Sends an OGG (Opus), MP3 or M4A file as a voice message.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'voice'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'voice' => Field::text('Voice message', 'A link to an OGG (Opus), MP3 or M4A file or the file id of one Telegram already has.', 'https://example.com/file'),
                'caption' => Field::textarea('Caption', 'Up to 1024 characters.'),
                ...$this->sendFields(buttons: true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $message = $this->call($context, $config, 'sendVoice', [
            'chat_id' => $chat,
            'voice' => $this->requiredString($config, 'voice', 'The voice message'),
            'caption' => $this->caption($config),
            ...$this->sendOptions($config),
        ]);

        return $this->shapeMessage(Cast::array($message));
    }
}
