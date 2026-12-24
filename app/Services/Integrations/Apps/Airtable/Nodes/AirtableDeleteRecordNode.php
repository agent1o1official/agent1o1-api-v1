<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Airtable\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'airtable_delete_record', category: 'airtable')]
class AirtableDeleteRecordNode extends AbstractAirtableNode
{
    public function name(): string
    {
        return 'Airtable: Delete Record';
    }

    public function description(): string
    {
        return 'Deletes a record. This can\'t be undone from here (Airtable keeps it in the base\'s trash for a while).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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
        $id = $this->recordId($config);

        $this->airtable($context, $config, 'DELETE', $this->tablePath($config).'/'.$id);

        return ['deleted' => true, 'record_id' => $id];
    }
}
