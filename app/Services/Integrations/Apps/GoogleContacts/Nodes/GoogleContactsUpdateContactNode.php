<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleContacts\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'google_contacts_update_contact', category: 'google_contacts')]
class GoogleContactsUpdateContactNode extends AbstractGoogleContactsNode
{
    public function name(): string
    {
        return 'Google Contacts: Update Contact';
    }

    public function description(): string
    {
        return 'Changes a contact. Fields you leave empty stay as they are; an email or phone you set replaces the old ones.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['resource_name'],
            'properties' => [
                ...$this->credentialFields(),
                'resource_name' => $this->resourceNameField(),
                ...$this->personFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $path = $this->personPath($config['resource_name']);
        $body = $this->personBody($config);

        if ($body === []) {
            throw new InvalidArgumentException('Google Contacts: choose at least one field to change.');
        }

        // An update must carry the contact's current etag, or Google refuses it as stale.
        $current = $this->get($context, $path, $config, ['personFields' => 'metadata']);

        $query = http_build_query(['updatePersonFields' => implode(',', array_keys($body)), 'personFields' => self::PERSON_FIELDS]);

        return $this->contact($this->patch($context, "{$path}:updateContact?{$query}", $config, [...$body, 'etag' => $current['etag'] ?? null]));
    }
}
