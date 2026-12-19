<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_mark_read', category: 'outlook')]
class OutlookMarkReadNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Mark as Read or Unread';
    }

    public function description(): string
    {
        return 'Marks a message read or unread.';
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
                'message_id' => Field::dynamic('Message', 'outlook.messages', 'Pick a recent email, or map a message ID from an earlier step.'),
                'state' => Field::select('Mark as', ['read' => 'Read', 'unread' => 'Unread'], null, 'read'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $read = ($config['state'] ?? 'read') !== 'unread';

        $this->patch($context, '/me/messages/'.$this->pathId($config, 'message_id', 'The message'), $config, ['isRead' => $read]);

        return ['message_id' => trim(Cast::string($config['message_id'])), 'is_read' => $read];
    }
}
