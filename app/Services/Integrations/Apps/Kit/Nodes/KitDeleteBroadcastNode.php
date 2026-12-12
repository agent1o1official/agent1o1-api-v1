<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_delete_broadcast', category: 'kit')]
class KitDeleteBroadcastNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Delete Broadcast';
    }

    public function description(): string
    {
        return 'Deletes a broadcast that has not been sent.';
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
                'broadcast_id' => Field::text('Broadcast id', null, '123'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'broadcast_id', 'The broadcast id');

        $this->kit($context, $config, 'DELETE', "/broadcasts/{$id}");

        return ['deleted' => true, 'broadcast_id' => $id];
    }
}
