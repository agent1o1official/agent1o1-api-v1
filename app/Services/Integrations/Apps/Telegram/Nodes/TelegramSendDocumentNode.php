<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_send_document', category: 'telegram')]
class TelegramSendDocumentNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Send Document';
    }

    public function description(): string
    {
        return 'Sends a file from a link or a Telegram file id (up to 50 MB through a link), with a caption.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'document'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'document' => Field::text('File', 'A link to the file or the file id of one Telegram already has.', 'https://example.com/file'),
                'caption' => Field::textarea('Caption', 'Up to 1024 characters.'),
                ...$this->sendFields(buttons: true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $message = $this->call($context, $config, 'sendDocument', [
            'chat_id' => $chat,
            'document' => $this->requiredString($config, 'document', 'The file'),
            'caption' => $this->caption($config),
            ...$this->sendOptions($config),
        ]);

        return $this->shapeMessage(Cast::array($message));
    }
}
