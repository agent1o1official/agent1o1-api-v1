<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_delete_message', category: 'telegram')]
class TelegramDeleteMessageNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Delete Message';
    }

    public function description(): string
    {
        return 'Deletes a message. A bot can delete its own messages, and others in groups where it is an admin.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);

        $this->call($context, $config, 'deleteMessage', ['chat_id' => $chat, 'message_id' => $this->requiredInt($config, 'message_id', 'The message id')]);

        return ['deleted' => true, 'chat_id' => $chat, 'message_id' => Cast::int($config['message_id'])];
    }
}
