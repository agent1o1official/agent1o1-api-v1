<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Salesforce\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'salesforce_find_record', category: 'salesforce')]
class SalesforceFindRecordNode extends AbstractSalesforceNode
{
    public function name(): string
    {
        return 'Salesforce: Find Record';
    }

    public function description(): string
    {
        return 'Finds the newest record of an object whose field equals a value. Says whether one was found.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['object', 'field', 'value'],
            'properties' => [
                ...$this->credentialFields(),
                'object' => Field::dynamic('Object', 'salesforce.objects', null, 'Contact', allowCustom: true),
                'field' => Field::text('Field', 'The API name, e.g. Email or External_Id__c.', 'Email'),
                'value' => Field::text('Equals'),
                'read_fields' => Field::advanced(Field::list('Fields to read', 'API names, one per row. Empty reads Id, Name and the usual fields.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $object = $this->apiName(Cast::string($config['object'] ?? ''));
        $field = $this->apiName(Cast::string($config['field'] ?? ''), 'The field');
        $fields = $this->selectFields($config, self::OBJECTS[$object] ?? ['Id', 'Name', 'CreatedDate']);
        $records = $this->query($context, $config, 'SELECT '.implode(', ', $fields)." FROM {$object} WHERE {$field} = ".$this->soqlText(Cast::string($config['value'] ?? '')).' ORDER BY CreatedDate DESC LIMIT 1', 1);

        return $records === [] ? ['found' => false] : [...$this->shapeRecord($records[0]), 'found' => true];
    }
}
