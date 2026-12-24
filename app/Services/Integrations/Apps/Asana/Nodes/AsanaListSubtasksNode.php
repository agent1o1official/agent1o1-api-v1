<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_list_subtasks', category: 'asana')]
class AsanaListSubtasksNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: List Subtasks';
    }

    public function description(): string
    {
        return 'Lists the subtasks of a task.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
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
        $tasks = $this->listAll($context, $config, '/tasks/'.$this->gid($config, 'task_id', 'The task').'/subtasks', ['opt_fields' => self::TASK_FIELDS], 100);

        return ['subtasks' => array_map($this->shapeTask(...), Cast::rows($tasks)), 'count' => count($tasks)];
    }
}
