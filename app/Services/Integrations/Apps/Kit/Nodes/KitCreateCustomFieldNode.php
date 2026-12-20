<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_create_custom_field', category: 'kit')]
class KitCreateCustomFieldNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Create Custom Field';
    }

    public function description(): string
    {
        return 'Adds a custom subscriber field.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['label'],
            'properties' => [
                ...$this->credentialFields(),
                'label' => Field::text('Label', null, 'Company'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $field = (array) (data_get((array) $this->kit($context, $config, 'POST', '/custom_fields', ['label' => $this->requiredString($config, 'label', 'The label')]), 'custom_field') ?? []);

        return ['id' => $field['id'] ?? null, 'key' => $field['key'] ?? null, 'label' => $field['label'] ?? null];
    }
}
