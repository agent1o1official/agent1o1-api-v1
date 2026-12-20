<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_add_to_automation', category: 'activecampaign')]
class ActiveCampaignAddToAutomationNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: Add Contact to Automation';
    }

    public function description(): string
    {
        return 'Starts a contact on an automation.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['automation_id', 'contact'],
            'properties' => [
                ...$this->credentialFields(),
                'automation_id' => Field::dynamic('Automation', 'activecampaign.automations', 'Pick an automation.', 'Welcome series', type: 'integer'),
                'contact' => $this->contactField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $automation = $this->numericId($config, 'automation_id', 'The automation');
        $contact = $this->contactId($context, $config);

        $entry = (array) (data_get((array) $this->ac($context, $config, 'POST', '/contactAutomations', ['contactAutomation' => ['contact' => $contact, 'automation' => $automation]]), 'contactAutomation') ?? []);

        return ['added' => true, 'automation_id' => $automation, 'contact_id' => $contact, 'entry_id' => isset($entry['id']) ? Cast::int($entry['id']) : null];
    }
}
