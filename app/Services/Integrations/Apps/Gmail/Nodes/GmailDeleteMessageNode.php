<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_delete_message', category: 'gmail')]
class GmailDeleteMessageNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Delete Message';
    }

    public function description(): string
    {
        return 'Moves a message to trash.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::dynamic('Message', 'gmail.messages', 'Pick a recent email, or map a message ID from an earlier step.', '18c2f0a1b2c3d4e5'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->post($context, '/users/me/messages/'.Cast::string($config['message_id']).'/trash', $config);

        return ['trashed' => true, 'message_id' => $config['message_id']];
    }
}
