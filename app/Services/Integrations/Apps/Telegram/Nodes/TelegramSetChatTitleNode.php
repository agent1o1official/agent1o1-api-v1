<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'telegram_set_chat_title', category: 'telegram')]
class TelegramSetChatTitleNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Set Chat Title';
    }

    public function description(): string
    {
        return 'Renames a group or channel the bot is an admin of.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'title'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'title' => Field::text('New title', '1 to 128 characters.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $title = $this->requiredString($config, 'title', 'The title');

        if (mb_strlen($title) > 128) {
            throw new InvalidArgumentException('The title is over Telegram\'s limit of 128 characters.');
        }

        $this->call($context, $config, 'setChatTitle', ['chat_id' => $chat, 'title' => $title]);

        return ['chat_id' => $chat, 'title' => $title];
    }
}
