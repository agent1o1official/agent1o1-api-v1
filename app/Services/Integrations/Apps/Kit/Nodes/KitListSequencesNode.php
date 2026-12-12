<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_list_sequences', category: 'kit')]
class KitListSequencesNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: List Sequences';
    }

    public function description(): string
    {
        return 'Lists the account\'s email sequences.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $sequences = $this->listAll($context, $config, '/sequences', 'sequences', [], 1000);

        return ['sequences' => array_map(fn (array $sequence): array => ['id' => $sequence['id'] ?? null, 'name' => $sequence['name'] ?? null, 'hold' => $sequence['hold'] ?? null, 'repeat' => $sequence['repeat'] ?? null, 'created_at' => $sequence['created_at'] ?? null], $sequences), 'count' => count($sequences)];
    }
}
