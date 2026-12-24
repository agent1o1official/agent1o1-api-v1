<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'hubspot_update_deal', category: 'hubspot')]
class HubSpotUpdateDealNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: Update Deal';
    }

    public function description(): string
    {
        return 'Changes a deal\'s properties. Only what is filled in changes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['record_id'],
            'properties' => [
                ...$this->credentialFields(),
                'record_id' => Field::text('Deal id', 'The id from a previous step (a number).', '51'),
                'name' => Field::text('Deal name', null, 'Acme annual plan'),
                'amount' => Field::text('Amount', 'A number, in the account\'s currency.', '4800'),
                'pipeline_id' => Field::advanced(Field::dynamic('Pipeline', 'hubspot.deal_pipelines', 'Empty uses the default pipeline.', 'Sales')),
                'stage_id' => Field::advanced(Field::dynamic('Stage', 'hubspot.deal_stages', null, 'Appointment scheduled', dependsOn: ['pipeline_id'])),
                'close_date' => Field::advanced(Field::datetime('Expected close')),
                'owner_id' => $this->ownerField(),
                'properties' => $this->extraPropertiesField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'record_id', 'The deal');
        $properties = $this->properties($config, ['name' => 'dealname', 'amount' => 'amount', 'pipeline_id' => 'pipeline', 'stage_id' => 'dealstage', 'close_date' => 'closedate', 'owner_id' => 'hubspot_owner_id']);

        if ($properties === []) {
            throw new InvalidArgumentException('Change at least one property.');
        }

        return $this->shapeRecord($this->hubspot($context, $config, 'PATCH', "/crm/v3/objects/deals/{$id}", [], ['properties' => $properties]));
    }
}
