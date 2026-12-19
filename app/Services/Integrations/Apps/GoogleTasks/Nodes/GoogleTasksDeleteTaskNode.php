<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleTasks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_tasks_delete_task', category: 'google_tasks')]
class GoogleTasksDeleteTaskNode extends AbstractGoogleTasksNode
{
    public function name(): string
    {
        return 'Google Tasks: Delete Task';
    }

    public function description(): string
    {
        return 'Deletes a task.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $this->delete($context, $this->tasksPath($config, Cast::string($config['task_id'])), $config);

        return ['deleted' => true, 'task_id' => $config['task_id']];
    }
}
