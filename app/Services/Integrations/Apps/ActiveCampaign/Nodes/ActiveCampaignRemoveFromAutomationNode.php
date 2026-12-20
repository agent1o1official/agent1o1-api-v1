<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_remove_from_automation', category: 'activecampaign')]
class ActiveCampaignRemoveFromAutomationNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: Remove Contact from Automation';
    }

    public function description(): string
    {
        return 'Takes a contact out of an automation they are in.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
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
        $entries = array_values(array_filter((array) (data_get((array) $this->ac($context, $config, 'GET', '/contactAutomations', query: ['filters[contact]' => $contact, 'filters[seriesid]' => $automation]), 'contactAutomations') ?? []), is_array(...)));

        if ($entries === []) {
            return ['removed' => false, 'automation_id' => $automation, 'contact_id' => $contact, 'reason' => 'The contact is not in this automation.'];
        }

        foreach ($entries as $entry) {
            $this->ac($context, $config, 'DELETE', '/contactAutomations/'.Cast::int($entry['id']));
        }

        return ['removed' => true, 'automation_id' => $automation, 'contact_id' => $contact];
    }
}
