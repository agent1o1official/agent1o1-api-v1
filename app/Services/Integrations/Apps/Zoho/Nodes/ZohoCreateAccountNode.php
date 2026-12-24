<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_create_account', category: 'zoho')]
class ZohoCreateAccountNode extends AbstractZohoNode
{
    public function name(): string
    {
        return 'Zoho CRM: Create Account';
    }

    public function description(): string
    {
        return 'Creates a account.';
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
                'website' => Field::text('Website'),
                'phone' => Field::advanced(Field::text('Phone')),
                'industry' => Field::advanced(Field::text('Industry')),
                'billing_city' => Field::advanced(Field::text('Billing city')),
                'billing_country' => Field::advanced(Field::text('Billing country')),
                'description' => Field::advanced(Field::textarea('Description')),
                'owner_id' => $this->ownerField(),
                'fields' => $this->extraFieldsField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $fields = $this->writeFields($config, ['name' => 'Account_Name', 'website' => 'Website', 'phone' => 'Phone', 'industry' => 'Industry', 'billing_city' => 'Billing_City', 'billing_country' => 'Billing_Country', 'description' => 'Description', 'owner_id' => 'Owner'], ['Owner']);

        $row = $this->written($this->zoho($context, $config, 'POST', '/Accounts', [], ['data' => [$fields]]));

        return ['id' => data_get($row, 'details.id'), 'module' => 'Accounts', 'created_at' => data_get($row, 'details.Created_Time')];
    }
}
