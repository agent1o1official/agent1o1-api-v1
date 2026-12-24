<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleContacts\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_contacts_delete_contact', category: 'google_contacts')]
class GoogleContactsDeleteContactNode extends AbstractGoogleContactsNode
{
    public function name(): string
    {
        return 'Google Contacts: Delete Contact';
    }

    public function description(): string
    {
        return 'Deletes a contact.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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
        $this->delete($context, $this->personPath($config['resource_name']).':deleteContact', $config);

        return ['deleted' => true, 'resource_name' => $config['resource_name']];
    }
}
