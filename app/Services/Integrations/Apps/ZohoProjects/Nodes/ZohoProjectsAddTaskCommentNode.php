<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoProjects\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_projects_add_task_comment', category: 'zoho_projects')]
class ZohoProjectsAddTaskCommentNode extends AbstractZohoProjectsNode
{
    public function name(): string
    {
        return 'Zoho Projects: Add Task Comment';
    }

    public function description(): string
    {
        return 'Adds a comment to a task.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['project_id', 'task_id', 'content'],
            'properties' => [
                ...$this->credentialFields(),
                'project_id' => $this->projectField(),
                'task_id' => Field::text('Task id', 'An id from a previous step (a long number).'),
                'content' => Field::textarea('Comment'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $project = $this->numericId($config, 'project_id', 'The project');
        $id = $this->numericId($config, 'task_id', 'The task');
        $comment = $this->projects($context, $config, 'POST', "/projects/{$project}/tasks/{$id}/comments", [], ['content' => $this->requiredString($config, 'content', 'The comment')]);

        return ['added' => true, 'task_id' => $id, 'id' => data_get($comment, 'comments.0.id') !== null ? Cast::string(data_get($comment, 'comments.0.id')) : null];
    }
}
