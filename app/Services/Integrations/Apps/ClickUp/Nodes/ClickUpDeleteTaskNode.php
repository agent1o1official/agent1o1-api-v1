<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'clickup_delete_task', category: 'clickup')]
class ClickUpDeleteTaskNode extends AbstractClickUpNode
{
    public function name(): string
    {
        return 'ClickUp: Delete Task';
    }

    public function description(): string
    {
        return 'Deletes a task for good.';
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
                'task_id' => Field::text('Task', 'The task id, from Create Task or List Tasks.', '86abc123'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->taskId($config);

        $this->clickup($context, $config, 'DELETE', "/task/{$id}");

        return ['deleted' => true, 'task_id' => $id];
    }
}
