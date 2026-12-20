<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_create_list', category: 'klaviyo')]
class KlaviyoCreateListNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: Create List';
    }

    public function description(): string
    {
        return 'Creates a list.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Name', null, 'Newsletter'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeList(Cast::array(data_get((array) $this->klaviyo($context, $config, 'POST', '/lists/', ['data' => ['type' => 'list', 'attributes' => ['name' => $this->requiredString($config, 'name', 'The name')]]]), 'data') ?? []));
    }
}
