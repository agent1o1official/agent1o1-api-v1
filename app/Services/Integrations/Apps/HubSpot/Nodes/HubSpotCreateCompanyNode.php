<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'hubspot_create_company', category: 'hubspot')]
class HubSpotCreateCompanyNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: Create Company';
    }

    public function description(): string
    {
        return 'Creates a company. Properties not in the fields below go in the JSON map.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Name', null, 'Acme Inc.'),
                'domain' => Field::text('Website domain', null, 'acme.com'),
                'industry' => Field::advanced(Field::text('Industry', 'HubSpot\'s value, e.g. COMPUTER_SOFTWARE.')),
                'phone' => Field::advanced(Field::text('Phone')),
                'city' => Field::advanced(Field::text('City')),
                'country' => Field::advanced(Field::text('Country')),
                'owner_id' => $this->ownerField(),
                'properties' => $this->extraPropertiesField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $properties = $this->properties($config, ['name' => 'name', 'domain' => 'domain', 'industry' => 'industry', 'phone' => 'phone', 'city' => 'city', 'country' => 'country', 'owner_id' => 'hubspot_owner_id']);

        if ($properties === []) {
            throw new InvalidArgumentException('Give at least one property for the company.');
        }

        $record = $this->hubspot($context, $config, 'POST', '/crm/v3/objects/companies', [], ['properties' => $properties]);

        return $this->shapeRecord($record);
    }
}
