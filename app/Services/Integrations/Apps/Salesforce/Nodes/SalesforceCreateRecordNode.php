<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Salesforce\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'salesforce_create_record', category: 'salesforce')]
class SalesforceCreateRecordNode extends AbstractSalesforceNode
{
    public function name(): string
    {
        return 'Salesforce: Create Record (any object)';
    }

    public function description(): string
    {
        return 'Creates a record of any object, standard or custom, from a JSON map of fields.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['object', 'fields'],
            'properties' => [
                ...$this->credentialFields(),
                'object' => Field::dynamic('Object', 'salesforce.objects', null, 'Invoice__c', allowCustom: true),
                'fields' => Field::json('Fields (JSON)', 'By API name, e.g. {"Name": "INV-1001", "Amount__c": 120}.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $object = $this->apiName(Cast::string($config['object'] ?? ''));
        $fields = $this->writeFields($config, []);

        if ($fields === []) {
            throw new InvalidArgumentException('Give at least one field.');
        }

        $created = $this->salesforce($context, $config, 'POST', "/sobjects/{$object}", [], $fields);

        return ['id' => $created['id'] ?? null, 'object' => $object, 'success' => (bool) ($created['success'] ?? false)];
    }
}
