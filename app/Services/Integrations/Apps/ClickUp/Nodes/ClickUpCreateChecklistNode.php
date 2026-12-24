<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'clickup_create_checklist', category: 'clickup')]
class ClickUpCreateChecklistNode extends AbstractClickUpNode
{
    public function name(): string
    {
        return 'ClickUp: Add Checklist to Task';
    }

    public function description(): string
    {
        return 'Adds a checklist to a task, with its first items.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['task_id', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'task_id' => Field::text('Task', 'The task id, from Create Task or List Tasks.', '86abc123'),
                'name' => Field::text('Name', null, 'Launch steps'),
                'items' => Field::list('Items', 'One item per row.', 'Write the email'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->taskId($config);
        $items = array_values(array_filter(array_map(fn (mixed $item): string => trim(Cast::string($item)), (array) ($config['items'] ?? []))));
        $checklist = (array) ($this->clickup($context, $config, 'POST', "/task/{$id}/checklist", [], ['name' => $this->requiredString($config, 'name', 'The name')])['checklist'] ?? []);
        $checklistId = preg_match('/^[A-Za-z0-9-]+$/', Cast::string($checklist['id'] ?? '')) === 1 ? Cast::string($checklist['id']) : null;

        foreach ($checklistId === null ? [] : $items as $item) {
            $this->clickup($context, $config, 'POST', "/checklist/{$checklistId}/checklist_item", [], ['name' => $item]);
        }

        return ['id' => $checklistId, 'name' => $checklist['name'] ?? null, 'task_id' => $id, 'items_added' => $checklistId === null ? 0 : count($items)];
    }
}
