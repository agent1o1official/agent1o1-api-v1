<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_delete_message', category: 'outlook')]
class OutlookDeleteMessageNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Delete Message';
    }

    public function description(): string
    {
        return 'Deletes a message.';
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
                'message_id' => Field::dynamic('Message', 'outlook.messages', 'Pick a recent email, or map a message ID from an earlier step.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->delete($context, '/me/messages/'.rawurlencode(Cast::string($config['message_id'])), $config);
    }
}
