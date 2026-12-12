<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_list_broadcasts', category: 'kit')]
class KitListBroadcastsNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: List Broadcasts';
    }

    public function description(): string
    {
        return 'Lists broadcasts (one-off emails), newest first.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $broadcasts = $this->listAll($context, $config, '/broadcasts', 'broadcasts', [], $this->limit($config, 50));

        return ['broadcasts' => array_map($this->shapeBroadcast(...), $broadcasts), 'count' => count($broadcasts)];
    }
}
