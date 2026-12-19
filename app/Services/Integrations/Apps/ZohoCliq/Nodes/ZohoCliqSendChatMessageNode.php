<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCliq\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_cliq_send_chat_message', category: 'zoho_cliq')]
class ZohoCliqSendChatMessageNode extends AbstractZohoCliqNode
{
    public function name(): string
    {
        return 'Zoho Cliq: Send Chat Message';
    }

    public function description(): string
    {
        return 'Posts a message to a chat (a group or direct chat) by its chat id.';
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
                'chat_id' => Field::text('Chat id', 'From a previous step, e.g. CT_2230...'),
                'text' => Field::textarea('Message'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chatId($config);

        $sent = $this->cliq($context, $config, 'POST', "/chats/{$chat}/message", [], ['text' => $this->requiredString($config, 'text', 'The message')]);

        return ['sent' => true, 'chat_id' => $chat, 'id' => isset($sent['message_id']) ? Cast::string($sent['message_id']) : (isset($sent['id']) ? Cast::string($sent['id']) : null)];
    }
}
