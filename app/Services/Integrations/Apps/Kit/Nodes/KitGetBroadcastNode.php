<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_get_broadcast', category: 'kit')]
class KitGetBroadcastNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Get Broadcast';
    }

    public function description(): string
    {
        return 'Gets a broadcast, with its content and send time.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['broadcast_id'],
            'properties' => [
                ...$this->credentialFields(),
                'broadcast_id' => Field::text('Broadcast id', 'From List Broadcasts or Create Broadcast.', '123'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'broadcast_id', 'The broadcast id');
        $broadcast = (array) (data_get((array) $this->kit($context, $config, 'GET', "/broadcasts/{$id}"), 'broadcast') ?? []);

        return [...$this->shapeBroadcast(Cast::array($broadcast)), 'content' => $broadcast['content'] ?? null];
    }
}
