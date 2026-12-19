<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'telegram_set_chat_description', category: 'telegram')]
class TelegramSetChatDescriptionNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Set Chat Description';
    }

    public function description(): string
    {
        return 'Changes the description of a group or channel the bot is an admin of.';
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
                'description' => Field::textarea('New description', 'Up to 255 characters. Empty removes it.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $description = Cast::string($config['description'] ?? '');

        if (mb_strlen($description) > 255) {
            throw new InvalidArgumentException('The description is over Telegram\'s limit of 255 characters.');
        }

        $this->call($context, $config, 'setChatDescription', ['chat_id' => $chat, 'description' => $description]);

        return ['chat_id' => $chat, 'description' => $description];
    }
}
