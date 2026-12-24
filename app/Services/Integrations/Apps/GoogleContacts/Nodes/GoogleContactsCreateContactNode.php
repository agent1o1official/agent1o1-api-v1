<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleContacts\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'google_contacts_create_contact', category: 'google_contacts')]
class GoogleContactsCreateContactNode extends AbstractGoogleContactsNode
{
    public function name(): string
    {
        return 'Google Contacts: Create Contact';
    }

    public function description(): string
    {
        return 'Adds a contact.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->personFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $body = $this->personBody($config);

        if ($body === []) {
            throw new InvalidArgumentException('Google Contacts: fill in at least a name, an email address or a phone number.');
        }

        return $this->contact($this->post($context, '/people:createContact?'.http_build_query(['personFields' => self::PERSON_FIELDS]), $config, $body));
    }
}
