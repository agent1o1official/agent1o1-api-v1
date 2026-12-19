<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_move_task_to_section', category: 'asana')]
class AsanaMoveTaskToSectionNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: Move Task to Section';
    }

    public function description(): string
    {
        return 'Moves a task to a section of one of its projects.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['task_id', 'section_id'],
            'properties' => [
                ...$this->credentialFields(),
                'task_id' => Field::text('Task', 'The task id, from Create Task or List Tasks.', '1204567890123456'),
                'workspace_id' => $this->workspaceField(),
                'project_id' => $this->projectField(),
                'section_id' => Field::dynamic('Section', 'asana.sections', null, 'Done', dependsOn: ['project_id']),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->gid($config, 'task_id', 'The task');
        $section = $this->gid($config, 'section_id', 'The section');

        $this->asana($context, $config, 'POST', "/sections/{$section}/addTask", [], ['task' => $id]);

        return ['moved' => true, 'task_id' => $id, 'section_id' => $section];
    }
}
