<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_modify_message', category: 'gmail')]
class GmailModifyMessageNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Modify Message';
    }

    public function description(): string
    {
        return 'Adds or removes labels on a message.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::dynamic('Message', 'gmail.messages', 'Pick a recent email, or map a message ID from an earlier step.', '18c2f0a1b2c3d4e5'),
                'add_label_ids' => Field::dynamic('Add labels', 'gmail.labels', multiple: true, type: 'array'),
                'remove_label_ids' => Field::dynamic('Remove labels', 'gmail.labels', 'Remove UNREAD to mark as read, INBOX to archive.', multiple: true, type: 'array'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, '/users/me/messages/'.Cast::string($config['message_id']).'/modify', $config, [
            'addLabelIds' => $config['add_label_ids'] ?? [],
            'removeLabelIds' => $config['remove_label_ids'] ?? [],
        ]);
    }
}
