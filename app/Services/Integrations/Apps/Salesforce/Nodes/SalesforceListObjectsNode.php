<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Salesforce\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'salesforce_list_objects', category: 'salesforce')]
class SalesforceListObjectsNode extends AbstractSalesforceNode
{
    public function name(): string
    {
        return 'Salesforce: List Objects';
    }

    public function description(): string
    {
        return 'Lists the objects in the org you can create records of, standard and custom.';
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
        $objects = array_values(array_filter((array) ($this->salesforce($context, $config, 'GET', '/sobjects')['sobjects'] ?? []), fn (mixed $object): bool => is_array($object) && ($object['createable'] ?? false)));

        return ['objects' => array_map(fn (array $object): array => ['name' => $object['name'] ?? null, 'label' => $object['label'] ?? null, 'custom' => (bool) ($object['custom'] ?? false)], $objects), 'count' => count($objects)];
    }
}
