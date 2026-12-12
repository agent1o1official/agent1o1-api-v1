<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Gmail\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'gmail_add_label', category: 'gmail')]
class GmailAddLabelNode extends AbstractGmailNode
{
    public function name(): string
    {
        return 'Gmail: Add Label';
    }

    public function description(): string
    {
        return 'Adds labels to a message.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id', 'label_ids'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::dynamic('Message', 'gmail.messages', 'Pick a recent email, or map a message ID from an earlier step.', '18c2f0a1b2c3d4e5'),
                'label_ids' => Field::dynamic('Labels', 'gmail.labels', multiple: true, type: 'array'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, '/users/me/messages/'.Cast::string($config['message_id']).'/modify', $config, [
            'addLabelIds' => (array) $config['label_ids'],
            'removeLabelIds' => [],
        ]);
    }
}
