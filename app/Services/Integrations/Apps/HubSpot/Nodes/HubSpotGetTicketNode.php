<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'hubspot_get_ticket', category: 'hubspot')]
class HubSpotGetTicketNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: Get Ticket';
    }

    public function description(): string
    {
        return 'Reads a ticket by id.';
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
                'record_id' => Field::text('Ticket', 'The id from a previous step (a number).'),
                'read_properties' => Field::advanced(Field::list('More properties to read', 'One property name per row.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'record_id', 'The ticket');
        $response = $this->hubspotResponse($context, $config, 'GET', "/crm/v3/objects/tickets/{$id}", ['properties' => implode(',', $this->readProperties($config, 'tickets'))]);

        if ($response->status() === 404) {
            return ['found' => false, 'id' => $id];
        }

        $this->assertOk($response);

        return [...$this->shapeRecord(Cast::array($response->json())), 'found' => true];
    }
}
