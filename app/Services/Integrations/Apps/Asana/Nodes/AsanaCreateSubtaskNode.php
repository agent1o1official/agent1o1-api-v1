<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_create_subtask', category: 'asana')]
class AsanaCreateSubtaskNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: Create Subtask';
    }

    public function description(): string
    {
        return 'Adds a subtask under a task.';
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
                'task_id' => Field::text('Task', 'The task id, from Create Task or List Tasks.', '1204567890123456'),
                'name' => Field::text('Name'),
                'notes' => Field::textarea('Description'),
                'assignee' => Field::advanced(Field::text('Assignee', 'me, an email address, or a user id.', 'me')),
                'due_on' => Field::advanced(Field::text('Due date', 'A day, like 2026-03-31.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->gid($config, 'task_id', 'The task');
        $task = (array) $this->asana($context, $config, 'POST', "/tasks/{$id}/subtasks", ['opt_fields' => self::TASK_FIELDS], [
            'name' => $this->requiredString($config, 'name', 'The name'),
            'notes' => filled($config['notes'] ?? null) ? Cast::string($config['notes']) : null,
            'assignee' => filled($config['assignee'] ?? null) ? $this->person($config['assignee']) : null,
            'due_on' => $this->day($config, 'due_on'),
        ])['data'];

        return $this->shapeTask(Cast::array($task));
    }
}
