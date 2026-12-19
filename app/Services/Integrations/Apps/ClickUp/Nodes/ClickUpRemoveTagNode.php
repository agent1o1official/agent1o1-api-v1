<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'clickup_remove_tag', category: 'clickup')]
class ClickUpRemoveTagNode extends AbstractClickUpNode
{
    public function name(): string
    {
        return 'ClickUp: Remove Tag from Task';
    }

    public function description(): string
    {
        return 'Takes a tag off a task.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['task_id', 'tag'],
            'properties' => [
                ...$this->credentialFields(),
                'task_id' => Field::text('Task', 'The task id, from Create Task or List Tasks.', '86abc123'),
                'tag' => Field::text('Tag name', null, 'Urgent'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->taskId($config);
        $tag = $this->requiredString($config, 'tag', 'The tag');

        $this->clickup($context, $config, 'DELETE', "/task/{$id}/tag/".rawurlencode($tag));

        return ['removed' => true, 'task_id' => $id, 'tag' => $tag];
    }
}
