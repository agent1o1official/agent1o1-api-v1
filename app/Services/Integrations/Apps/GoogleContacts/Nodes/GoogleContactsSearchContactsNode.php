<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleContacts\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_contacts_search_contacts', category: 'google_contacts')]
class GoogleContactsSearchContactsNode extends AbstractGoogleContactsNode
{
    public function name(): string
    {
        return 'Google Contacts: Search Contacts';
    }

    public function description(): string
    {
        return 'Finds contacts by name, email address or phone number.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['query'],
            'properties' => [
                ...$this->credentialFields(),
                'query' => Field::text('Search for', 'Part of a name, an email address or a phone number.', 'ada@example.com'),
                'max_results' => Field::integer('Max results', null, 10, 1, 30),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->get($context, '/people:searchContacts', $config, [
            'query' => $config['query'],
            'readMask' => self::PERSON_FIELDS,
            'pageSize' => $config['max_results'] ?? 10,
        ]);

        return ['contacts' => array_map(
            fn (array $result): array => $this->contact(Cast::array($result['person'] ?? [])),
            Cast::rows($response['results'] ?? []),
        )];
    }
}
