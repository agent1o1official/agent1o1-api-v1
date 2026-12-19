<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Airtable\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'airtable_get_record', category: 'airtable')]
class AirtableGetRecordNode extends AbstractAirtableNode
{
    public function name(): string
    {
        return 'Airtable: Get Record';
    }

    public function description(): string
    {
        return 'Reads one record.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['base_id', 'table', 'record_id'],
            'properties' => [
                ...$this->credentialFields(),
                'base_id' => $this->baseField(),
                'table' => $this->tableField(),
                'record_id' => Field::text('Record', 'The record id (starts with rec), from a previous step.', 'recAbc123def456'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeRecord($this->airtable($context, $config, 'GET', $this->tablePath($config).'/'.$this->recordId($config)));
    }
}
