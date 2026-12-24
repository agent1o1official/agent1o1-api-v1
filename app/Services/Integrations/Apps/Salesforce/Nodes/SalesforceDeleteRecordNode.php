<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Salesforce\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'salesforce_delete_record', category: 'salesforce')]
class SalesforceDeleteRecordNode extends AbstractSalesforceNode
{
    public function name(): string
    {
        return 'Salesforce: Delete Record (any object)';
    }

    public function description(): string
    {
        return 'Deletes a record of any object. Salesforce keeps it in the recycle bin for 15 days.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['object', 'record_id'],
            'properties' => [
                ...$this->credentialFields(),
                'object' => Field::dynamic('Object', 'salesforce.objects', null, 'Lead', allowCustom: true),
                'record_id' => Field::text('Record id', 'An id from a previous step.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $object = $this->apiName(Cast::string($config['object'] ?? ''));
        $id = $this->recordId($config);

        $this->salesforce($context, $config, 'DELETE', "/sobjects/{$object}/{$id}");

        return ['deleted' => true, 'id' => $id, 'object' => $object];
    }
}
