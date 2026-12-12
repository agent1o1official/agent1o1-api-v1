<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoDesk\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_desk_create_contact', category: 'zoho_desk')]
class ZohoDeskCreateContactNode extends AbstractZohoDeskNode
{
    public function name(): string
    {
        return 'Zoho Desk: Create Contact';
    }

    public function description(): string
    {
        return 'Adds a customer contact.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['last_name'],
            'properties' => [
                ...$this->credentialFields(),
                'first_name' => Field::text('First name'),
                'last_name' => Field::text('Last name'),
                'email' => Field::text('Email', null, 'ada@example.com'),
                'phone' => Field::advanced(Field::text('Phone')),
                'account_id' => Field::advanced(Field::text('Company id', 'A long number, from a previous step.')),
                'description' => Field::advanced(Field::textarea('Notes')),
                'custom_fields' => Field::advanced(Field::json('Custom fields (JSON)', 'By API name, e.g. {"cf_plan": "Gold"}.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $contact = $this->desk($context, $config, 'POST', '/contacts', [], array_filter([
            'firstName' => filled($config['first_name'] ?? null) ? trim(Cast::string($config['first_name'])) : null,
            'lastName' => $this->requiredString($config, 'last_name', 'The last name'),
            'email' => filled($config['email'] ?? null) ? $this->email($config) : null,
            'phone' => filled($config['phone'] ?? null) ? trim(Cast::string($config['phone'])) : null,
            'accountId' => $this->optionalId($config, 'account_id', 'The company'),
            'description' => filled($config['description'] ?? null) ? Cast::string($config['description']) : null,
            'cf' => $this->customFields($config) ?: null,
        ], fn (mixed $value): bool => $value !== null));

        return $this->shapeContact($contact);
    }
}
