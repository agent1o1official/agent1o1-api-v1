<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_approve_chat_join_request', category: 'telegram')]
class TelegramApproveChatJoinRequestNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Approve Join Request';
    }

    public function description(): string
    {
        return 'Lets someone who asked to join a group or channel in.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'user_id'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'user_id' => Field::integer('Person id', 'From the "Join request" trigger.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $user = $this->requiredInt($config, 'user_id', 'The person id');

        $this->call($context, $config, 'approveChatJoinRequest', ['chat_id' => $chat, 'user_id' => $user]);

        return ['approved' => true, 'chat_id' => $chat, 'user_id' => $user];
    }
}
