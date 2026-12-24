<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Resend\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'resend_delete_broadcast', category: 'resend')]
class ResendDeleteBroadcastNode extends AbstractResendNode
{
    public function name(): string
    {
        return 'Resend: Delete Broadcast';
    }

    public function description(): string
    {
        return 'Deletes a broadcast that has not been sent. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['broadcast_id'],
            'properties' => [
                ...$this->credentialFields(),
                'broadcast_id' => Field::text('Broadcast id'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->resend($context, $config, 'DELETE', '/broadcasts/'.$this->pathPart($config, 'broadcast_id', 'The broadcast id'));

        return ['deleted' => true, 'broadcast_id' => trim(Cast::string($config['broadcast_id']))];
    }
}
