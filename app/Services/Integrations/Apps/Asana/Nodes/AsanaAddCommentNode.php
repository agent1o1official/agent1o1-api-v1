<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_add_comment', category: 'asana')]
class AsanaAddCommentNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: Add Comment';
    }

    public function description(): string
    {
        return 'Comments on a task.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['task_id', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                'task_id' => Field::text('Task', 'The task id, from Create Task or List Tasks.', '1204567890123456'),
                'text' => Field::textarea('Comment'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->gid($config, 'task_id', 'The task');
        $story = (array) $this->asana($context, $config, 'POST', "/tasks/{$id}/stories", ['opt_fields' => 'text,created_at,created_by.name'], ['text' => $this->requiredString($config, 'text', 'The comment')])['data'];

        return ['id' => $story['gid'] ?? null, 'task_id' => $id, 'text' => $story['text'] ?? null, 'created_at' => $story['created_at'] ?? null, 'author' => data_get($story, 'created_by.name')];
    }
}
