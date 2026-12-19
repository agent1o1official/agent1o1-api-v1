<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_delete_deal', category: 'zoho')]
class ZohoDeleteDealNode extends AbstractZohoNode
{
    public function name(): string
    {
        return 'Zoho CRM: Delete Deal';
    }

    public function description(): string
    {
        return 'Deletes a deal. Zoho keeps it in the recycle bin for 60 days.';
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
                'record_id' => Field::text('Record id', 'An id from a previous step.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->recordId($config);

        $this->written($this->zoho($context, $config, 'DELETE', '/Deals', ['ids' => $id]));

        return ['deleted' => true, 'id' => $id, 'module' => 'Deals'];
    }
}
