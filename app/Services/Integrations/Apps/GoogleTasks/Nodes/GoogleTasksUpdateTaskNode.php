<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleTasks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'google_tasks_update_task', category: 'google_tasks')]
class GoogleTasksUpdateTaskNode extends AbstractGoogleTasksNode
{
    public function name(): string
    {
        return 'Google Tasks: Update Task';
    }

    public function description(): string
    {
        return 'Changes a task, or marks it done or not done. Fields you leave empty stay as they are.';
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
                'task_list_id' => Field::dynamic('Task list', 'google_tasks.lists', 'Defaults to your main list.', '@default'),
                'task_id' => Field::dynamic('Task', 'google_tasks.tasks', 'Pick a task, or map a task ID from an earlier step.', uses: ['task_list_id']),
                'title' => Field::text('Title', 'Leave empty to keep it.'),
                'notes' => Field::textarea('Notes', 'Leave empty to keep them.'),
                'due' => Field::datetime('Due date', 'Leave empty to keep it. Only the date is kept.'),
                'status' => Field::select('Status', [
                    'completed' => 'Done',
                    'needsAction' => 'Not done',
                ], 'Leave empty to keep it as it is.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $status = trim(Cast::string($config['status'] ?? ''));

        $body = array_filter([
            'title' => trim(Cast::string($config['title'] ?? '')) ?: null,
            'notes' => trim(Cast::string($config['notes'] ?? '')) ?: null,
            'due' => $this->dueDate($config['due'] ?? null),
            'status' => $status !== '' ? $status : null,
        ], fn (mixed $value): bool => $value !== null);

        // Reopening a task must also clear the time it was finished (JSON null).
        if ($status === 'needsAction') {
            $body['completed'] = null;
        }

        if ($body === []) {
            throw new InvalidArgumentException('Google Tasks: choose at least one field to change.');
        }

        return $this->patch($context, $this->tasksPath($config, Cast::string($config['task_id'])), $config, $body);
    }
}
