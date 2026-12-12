<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Salesforce\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'salesforce_create_task', category: 'salesforce')]
class SalesforceCreateTaskNode extends AbstractSalesforceNode
{
    public function name(): string
    {
        return 'Salesforce: Create Task';
    }

    public function description(): string
    {
        return 'Creates a task.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['subject'],
            'properties' => [
                ...$this->credentialFields(),
                'subject' => Field::text('Subject', null, 'Call Ada about the quote'),
                'status' => Field::advanced(Field::text('Status', 'e.g. Not Started, Completed.')),
                'priority' => Field::advanced(Field::text('Priority', 'e.g. Normal, High.')),
                'due_date' => Field::advanced(Field::text('Due date', 'A day, like 2026-03-31.')),
                'who_id' => Field::advanced(Field::text('About person (lead or contact id)')),
                'what_id' => Field::advanced(Field::text('About record (account or opportunity id)')),
                'description' => Field::advanced(Field::textarea('Description')),
                'owner_id' => $this->ownerField('Assigned to'),
                'fields' => $this->extraFieldsField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $fields = $this->writeFields($config, ['subject' => 'Subject', 'status' => 'Status', 'priority' => 'Priority', 'due_date' => 'ActivityDate', 'who_id' => 'WhoId', 'what_id' => 'WhatId', 'description' => 'Description', 'owner_id' => 'OwnerId']);
        $created = $this->salesforce($context, $config, 'POST', '/sobjects/Task', [], $fields);

        return ['id' => $created['id'] ?? null, 'object' => 'Task', 'success' => (bool) ($created['success'] ?? false)];
    }
}
