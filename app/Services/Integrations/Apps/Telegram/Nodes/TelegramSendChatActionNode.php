<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_send_chat_action', category: 'telegram')]
class TelegramSendChatActionNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Send Chat Action';
    }

    public function description(): string
    {
        return 'Shows "typing…" or "sending a photo…" in a chat for a few seconds, while a longer step runs.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'action' => Field::select('Action', ['typing' => 'Typing', 'upload_photo' => 'Sending a photo', 'record_video' => 'Recording a video', 'upload_video' => 'Sending a video', 'record_voice' => 'Recording a voice message', 'upload_voice' => 'Sending a voice message', 'upload_document' => 'Sending a file', 'find_location' => 'Choosing a location'], null, 'typing'),
                'thread_id' => Field::advanced(Field::integer('Topic (thread) id')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $action = Cast::string($config['action'] ?? 'typing');
        $thread = $config['thread_id'] ?? null;

        $this->call($context, $config, 'sendChatAction', ['chat_id' => $chat, 'action' => $action, 'message_thread_id' => is_numeric($thread) ? Cast::int($thread) : null]);

        return ['sent' => true, 'chat_id' => $chat, 'action' => $action];
    }
}
