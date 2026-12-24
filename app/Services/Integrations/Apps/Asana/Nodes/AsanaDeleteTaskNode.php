<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_delete_task', category: 'asana')]
class AsanaDeleteTaskNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: Delete Task';
    }

    public function description(): string
    {
        return 'Deletes a task. Asana keeps it in the deleted items for 30 days.';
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
                'task_id' => Field::text('Task', 'The task id, from Create Task or List Tasks.', '1204567890123456'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->gid($config, 'task_id', 'The task');

        $this->asana($context, $config, 'DELETE', "/tasks/{$id}");

        return ['deleted' => true, 'task_id' => $id];
    }
}
