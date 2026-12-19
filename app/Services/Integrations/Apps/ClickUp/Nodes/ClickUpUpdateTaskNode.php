<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'clickup_update_task', category: 'clickup')]
class ClickUpUpdateTaskNode extends AbstractClickUpNode
{
    public function name(): string
    {
        return 'ClickUp: Update Task';
    }

    public function description(): string
    {
        return 'Changes a task\'s name, description, status, priority, due date or assignees. Only what is filled in changes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['task_id'],
            'properties' => [
                ...$this->credentialFields(),
                'task_id' => Field::text('Task', 'The task id, from Create Task or List Tasks.', '86abc123'),
                'name' => Field::text('Name'),
                'description' => Field::textarea('Description'),
                'status' => Field::text('Status', 'A status of the task\'s list, e.g. complete.'),
                'priority' => Field::advanced(Field::select('Priority', ['none' => 'None', 'urgent' => 'Urgent', 'high' => 'High', 'normal' => 'Normal', 'low' => 'Low'], null, 'none')),
                'due_date' => Field::advanced(Field::datetime('Due')),
                'add_assignee_ids' => Field::advanced(Field::list('Add assignees', 'One user id per row.')),
                'remove_assignee_ids' => Field::advanced(Field::list('Remove assignees', 'One user id per row.')),
                'archived' => Field::advanced(Field::select('Archive', ['unchanged' => 'Leave as it is', 'yes' => 'Archive', 'no' => 'Restore'], null, 'unchanged')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->taskId($config);
        $add = $this->numericIds($config['add_assignee_ids'] ?? [], 'An assignee');
        $remove = $this->numericIds($config['remove_assignee_ids'] ?? [], 'An assignee');
        $archived = Cast::string($config['archived'] ?? 'unchanged');
        $changes = [
            'name' => filled($config['name'] ?? null) ? trim(Cast::string($config['name'])) : null,
            'description' => filled($config['description'] ?? null) ? Cast::string($config['description']) : null,
            'status' => filled($config['status'] ?? null) ? trim(Cast::string($config['status'])) : null,
            'priority' => $this->priority($config),
            'due_date' => $this->millis($config, 'due_date'),
            'assignees' => $add === [] && $remove === [] ? null : ['add' => array_map(intval(...), $add), 'rem' => array_map(intval(...), $remove)],
            'archived' => in_array($archived, ['yes', 'no'], true) ? $archived === 'yes' : null,
        ];

        if (array_filter($changes, fn (mixed $value): bool => $value !== null) === []) {
            throw new InvalidArgumentException('Change at least one thing.');
        }

        return $this->shapeTask($this->clickup($context, $config, 'PUT', "/task/{$id}", [], $changes));
    }
}
