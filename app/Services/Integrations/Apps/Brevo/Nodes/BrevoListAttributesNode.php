<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_list_attributes', category: 'brevo')]
class BrevoListAttributesNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: List Contact Fields';
    }

    public function description(): string
    {
        return 'Lists the contact fields (attributes) the account has, with their types.';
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
        $attributes = array_values(array_filter((array) (data_get((array) $this->brevo($context, $config, 'GET', '/contacts/attributes'), 'attributes') ?? []), is_array(...)));

        return ['attributes' => array_map(fn (array $attribute): array => ['name' => $attribute['name'] ?? null, 'category' => $attribute['category'] ?? null, 'type' => $attribute['type'] ?? null], $attributes), 'count' => count($attributes)];
    }
}
