<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'clickup_list_comments', category: 'clickup')]
class ClickUpListCommentsNode extends AbstractClickUpNode
{
    public function name(): string
    {
        return 'ClickUp: List Comments';
    }

    public function description(): string
    {
        return 'Lists the comments on a task, newest first.';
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
                'task_id' => Field::text('Task', 'The task id, from Create Task or List Tasks.', '86abc123'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $comments = array_values(array_filter((array) ($this->clickup($context, $config, 'GET', '/task/'.$this->taskId($config).'/comment')['comments'] ?? []), is_array(...)));

        return ['comments' => array_map(fn (array $comment): array => ['id' => isset($comment['id']) ? Cast::string($comment['id']) : null, 'text' => $comment['comment_text'] ?? null, 'author' => data_get($comment, 'user.username'), 'date' => $this->isoFromMillis($comment['date'] ?? null), 'resolved' => (bool) ($comment['resolved'] ?? false)], $comments), 'count' => count($comments)];
    }
}
