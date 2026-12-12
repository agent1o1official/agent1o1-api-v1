<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_get_task', category: 'asana')]
class AsanaGetTaskNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: Get Task';
    }

    public function description(): string
    {
        return 'Reads a task with its project, section, tags and assignee.';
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
        return $this->shapeTask(Cast::array($this->asana($context, $config, 'GET', '/tasks/'.$this->gid($config, 'task_id', 'The task'), ['opt_fields' => self::TASK_FIELDS.',assignee.gid,parent.gid,projects.gid'])['data']));
    }
}
