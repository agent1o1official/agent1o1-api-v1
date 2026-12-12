<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleContacts\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_contacts_get_contact', category: 'google_contacts')]
class GoogleContactsGetContactNode extends AbstractGoogleContactsNode
{
    public function name(): string
    {
        return 'Google Contacts: Get Contact';
    }

    public function description(): string
    {
        return 'Reads one contact.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['resource_name'],
            'properties' => [
                ...$this->credentialFields(),
                'resource_name' => $this->resourceNameField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->contact($this->get($context, $this->personPath($config['resource_name']), $config, ['personFields' => self::PERSON_FIELDS]));
    }
}
