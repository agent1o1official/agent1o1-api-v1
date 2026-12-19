<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Airtable\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'airtable_create_record', category: 'airtable')]
class AirtableCreateRecordNode extends AbstractAirtableNode
{
    public function name(): string
    {
        return 'Airtable: Create Record';
    }

    public function description(): string
    {
        return 'Adds a record to a table.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['base_id', 'table', 'fields'],
            'properties' => [
                ...$this->credentialFields(),
                'base_id' => $this->baseField(),
                'table' => $this->tableField(),
                'fields' => Field::json('Fields (JSON)', 'Field names and values, e.g. {"Name": "Ada", "Status": "Todo"}.'),
                'typecast' => Field::advanced(Field::boolean('Convert values', 'Let Airtable turn text into the field\'s type (a date, a number, a new select option).', true)),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $record = $this->airtable($context, $config, 'POST', $this->tablePath($config), [], ['fields' => $this->fields($config), 'typecast' => (bool) ($config['typecast'] ?? true)]);

        return $this->shapeRecord($record);
    }
}
