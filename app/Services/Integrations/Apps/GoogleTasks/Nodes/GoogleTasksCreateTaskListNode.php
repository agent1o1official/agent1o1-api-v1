<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleTasks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_tasks_create_task_list', category: 'google_tasks')]
class GoogleTasksCreateTaskListNode extends AbstractGoogleTasksNode
{
    public function name(): string
    {
        return 'Google Tasks: Create Task List';
    }

    public function description(): string
    {
        return 'Creates a new task list.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['title'],
            'properties' => [
                ...$this->credentialFields(),
                'title' => Field::text('List name', null, 'Groceries'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, '/users/@me/lists', $config, ['title' => $config['title']]);
    }
}
