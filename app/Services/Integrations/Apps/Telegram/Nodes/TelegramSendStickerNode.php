<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_send_sticker', category: 'telegram')]
class TelegramSendStickerNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Send Sticker';
    }

    public function description(): string
    {
        return 'Sends a sticker from a link to a WEBP file or a Telegram file id.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'sticker'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'sticker' => Field::text('Sticker', 'A link to a WEBP, TGS or WEBM sticker or the file id of one Telegram already has.', 'https://example.com/file'),
                ...$this->sendFields(buttons: true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $message = $this->call($context, $config, 'sendSticker', [
            'chat_id' => $chat,
            'sticker' => $this->requiredString($config, 'sticker', 'The sticker'),
            ...$this->sendOptions($config),
        ]);

        return $this->shapeMessage(Cast::array($message));
    }
}
