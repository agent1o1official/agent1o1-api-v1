<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_create_customer', category: 'zoho_books')]
class ZohoBooksCreateCustomerNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: Create Customer';
    }

    public function description(): string
    {
        return 'Adds a customer.';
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
                'name' => Field::text('Name', 'The name shown on documents.', 'Acme Inc'),
                'company' => Field::text('Company'),
                'email' => Field::text('Email', null, 'billing@acme.com'),
                'first_name' => Field::advanced(Field::text('Contact first name')),
                'last_name' => Field::advanced(Field::text('Contact last name')),
                'phone' => Field::advanced(Field::text('Phone')),
                'currency_id' => Field::advanced(Field::text('Currency id', 'A long number. Empty uses the organization currency.')),
                'notes' => Field::advanced(Field::textarea('Notes')),
                'custom_fields' => Field::advanced(Field::json('Custom fields (JSON)', 'A list of label/value pairs, e.g. [{"customfield_id": "460000000012345", "value": "Gold"}].')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $email = filled($config['email'] ?? null) ? $this->email($config) : null;
        $person = array_filter(['first_name' => $config['first_name'] ?? null, 'last_name' => $config['last_name'] ?? null, 'email' => $email, 'phone' => $config['phone'] ?? null, 'is_primary_contact' => true], filled(...));

        $contact = $this->books($context, $config, 'POST', '/contacts', [], array_filter([
            'contact_name' => $this->requiredString($config, 'name', 'The name'),
            'company_name' => filled($config['company'] ?? null) ? trim(Cast::string($config['company'])) : null,
            'contact_type' => 'customer',
            'contact_persons' => count($person) > 1 ? [$person] : null,
            'currency_id' => $this->optionalId($config, 'currency_id', 'The currency'),
            'notes' => filled($config['notes'] ?? null) ? Cast::string($config['notes']) : null,
            'custom_fields' => $this->customFieldList($config) ?: null,
        ], fn (mixed $value): bool => $value !== null));

        return $this->shapeContact(Cast::array($contact['contact'] ?? []));
    }
}
