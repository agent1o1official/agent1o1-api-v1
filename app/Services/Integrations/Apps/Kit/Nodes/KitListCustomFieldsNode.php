<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_list_custom_fields', category: 'kit')]
class KitListCustomFieldsNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: List Custom Fields';
    }

    public function description(): string
    {
        return 'Lists the custom subscriber fields of the account.';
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
        $fields = $this->listAll($context, $config, '/custom_fields', 'custom_fields', [], 1000);

        return ['custom_fields' => array_map(fn (array $field): array => ['id' => $field['id'] ?? null, 'key' => $field['key'] ?? null, 'label' => $field['label'] ?? null], $fields), 'count' => count($fields)];
    }
}
