<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'hubspot_delete_contact', category: 'hubspot')]
class HubSpotDeleteContactNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: Delete Contact';
    }

    public function description(): string
    {
        return 'Deletes a contact. HubSpot keeps it in the recycling bin for 90 days.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['record_id'],
            'properties' => [
                ...$this->credentialFields(),
                'record_id' => Field::text('Contact id', 'The id from a previous step (a number).'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'record_id', 'The contact');

        $this->hubspot($context, $config, 'DELETE', "/crm/v3/objects/contacts/{$id}");

        return ['deleted' => true, 'id' => $id];
    }
}
