<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'hubspot_list_properties', category: 'hubspot')]
class HubSpotListPropertiesNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: List Properties';
    }

    public function description(): string
    {
        return 'Lists the properties of contacts, companies, deals or tickets, with their internal names and types.';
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
                'object' => Field::select('Of', ['contacts' => 'Contacts', 'companies' => 'Companies', 'deals' => 'Deals', 'tickets' => 'Tickets'], null, 'contacts'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $object = $this->objectOf($config);
        $properties = array_values(array_filter((array) ($this->hubspot($context, $config, 'GET', "/crm/v3/properties/{$object}")['results'] ?? []), is_array(...)));

        return ['properties' => array_map(fn (array $property): array => ['name' => $property['name'] ?? null, 'label' => $property['label'] ?? null, 'type' => $property['type'] ?? null, 'group' => $property['groupName'] ?? null, 'options' => array_values(array_map(fn (array $option): array => ['value' => $option['value'] ?? null, 'label' => $option['label'] ?? null], array_filter((array) ($property['options'] ?? []), is_array(...))))], $properties), 'count' => count($properties)];
    }
}
