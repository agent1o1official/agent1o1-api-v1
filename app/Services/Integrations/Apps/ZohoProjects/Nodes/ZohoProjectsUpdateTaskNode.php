<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoProjects\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'zoho_projects_update_task', category: 'zoho_projects')]
class ZohoProjectsUpdateTaskNode extends AbstractZohoProjectsNode
{
    public function name(): string
    {
        return 'Zoho Projects: Update Task';
    }

    public function description(): string
    {
        return 'Changes a task. Only what is filled in changes.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['project_id', 'task_id'],
            'properties' => [
                ...$this->credentialFields(),
                'project_id' => $this->projectField(),
                'task_id' => Field::text('Task id', 'An id from a previous step (a long number).'),
                'name' => Field::text('Task name'),
                'description' => Field::textarea('Description'),
                'owner_id' => Field::advanced($this->userField()),
                'priority' => Field::advanced(Field::select('Priority', ['None' => 'None', 'Low' => 'Low', 'Medium' => 'Medium', 'High' => 'High'])),
                'percent_complete' => Field::advanced(Field::integer('Percent complete', '100 completes the task.', null, 0, 100)),
                'due_date' => Field::advanced(Field::datetime('Due')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $project = $this->numericId($config, 'project_id', 'The project');
        $id = $this->numericId($config, 'task_id', 'The task');
        $owner = $this->optionalId($config, 'owner_id', 'The assignee');
        $body = array_filter([
            'name' => filled($config['name'] ?? null) ? trim(Cast::string($config['name'])) : null,
            'description' => filled($config['description'] ?? null) ? Cast::string($config['description']) : null,
            'owners_and_work' => $owner === null ? null : ['owners' => [['add' => [$owner]]]],
            'priority' => in_array($config['priority'] ?? null, ['None', 'Low', 'Medium', 'High'], true) ? $config['priority'] : null,
            'percent_complete' => filled($config['percent_complete'] ?? null) ? max(0, min(100, Cast::int($config['percent_complete']))) : null,
            'end_date' => $this->date($config, 'due_date'),
        ], fn (mixed $value): bool => $value !== null);

        if ($body === []) {
            throw new InvalidArgumentException('Change at least one thing.');
        }

        $task = $this->projects($context, $config, 'PATCH', "/projects/{$project}/tasks/{$id}", [], $body);

        return $this->shapeTask(Cast::array(data_get($task, 'tasks.0') ?? ['id' => $id]));
    }
}
