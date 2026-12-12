<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_send_draft', category: 'outlook')]
class OutlookSendDraftNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Send Draft';
    }

    public function description(): string
    {
        return 'Sends a draft made with Create Draft.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['message_id'],
            'properties' => [
                ...$this->credentialFields(),
                'message_id' => Field::text('Draft id', 'The id Create Draft returned.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->post($context, '/me/messages/'.$this->pathId($config, 'message_id', 'The message').'/send', $config);

        return ['sent' => true, 'message_id' => trim(Cast::string($config['message_id']))];
    }
}
