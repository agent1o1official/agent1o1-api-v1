<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Salesforce\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'salesforce_update_record', category: 'salesforce')]
class SalesforceUpdateRecordNode extends AbstractSalesforceNode
{
    public function name(): string
    {
        return 'Salesforce: Update Record (any object)';
    }

    public function description(): string
    {
        return 'Changes fields of a record of any object. The fields you leave out keep their values.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['object', 'record_id', 'fields'],
            'properties' => [
                ...$this->credentialFields(),
                'object' => Field::dynamic('Object', 'salesforce.objects', null, 'Invoice__c', allowCustom: true),
                'record_id' => Field::text('Record id', 'An id from a previous step.'),
                'fields' => Field::json('Fields (JSON)', 'By API name, e.g. {"Status__c": "Paid"}.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $object = $this->apiName(Cast::string($config['object'] ?? ''));
        $id = $this->recordId($config);
        $fields = $this->writeFields($config, []);

        if ($fields === []) {
            throw new InvalidArgumentException('Give at least one field.');
        }

        $this->salesforce($context, $config, 'PATCH', "/sobjects/{$object}/{$id}", [], $fields);

        return ['updated' => true, 'id' => $id, 'object' => $object];
    }
}
