<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'hubspot_get_contact', category: 'hubspot')]
class HubSpotGetContactNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: Get Contact';
    }

    public function description(): string
    {
        return 'Reads a contact by id, or by email address.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['record_id'],
            'properties' => [
                ...$this->credentialFields(),
                'record_id' => Field::text('Contact', 'The id (a number) or the email address.'),
                'read_properties' => Field::advanced(Field::list('More properties to read', 'One property name per row.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $value = trim(Cast::string($config['record_id'] ?? ''));
        $byEmail = str_contains($value, '@');
        $id = $byEmail ? rawurlencode($this->requiredString($config, 'record_id', 'The contact')) : $this->numericId($config, 'record_id', 'The contact');
        $response = $this->hubspotResponse($context, $config, 'GET', "/crm/v3/objects/contacts/{$id}", ['properties' => implode(',', $this->readProperties($config, 'contacts')), 'idProperty' => $byEmail ? 'email' : null]);

        if ($response->status() === 404) {
            return ['found' => false, 'id' => $byEmail ? null : $id];
        }

        $this->assertOk($response);

        return [...$this->shapeRecord(Cast::array($response->json())), 'found' => true];
    }
}
