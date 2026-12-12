<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_remove_task_from_project', category: 'asana')]
class AsanaRemoveTaskFromProjectNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: Remove Task from Project';
    }

    public function description(): string
    {
        return 'Takes a task out of a project. The task itself stays.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['task_id', 'project_id'],
            'properties' => [
                ...$this->credentialFields(),
                'task_id' => Field::text('Task', 'The task id, from Create Task or List Tasks.', '1204567890123456'),
                'workspace_id' => $this->workspaceField(),
                'project_id' => $this->projectField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->gid($config, 'task_id', 'The task');
        $project = $this->gid($config, 'project_id', 'The project');

        $this->asana($context, $config, 'POST', "/tasks/{$id}/removeProject", [], ['project' => $project]);

        return ['removed' => true, 'task_id' => $id, 'project_id' => $project];
    }
}
