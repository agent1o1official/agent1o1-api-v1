<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_search_tasks', category: 'asana')]
class AsanaSearchTasksNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: Search Tasks';
    }

    public function description(): string
    {
        return 'Finds tasks in a workspace by words, assignee, project or status. Asana only offers search on paid plans.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'workspace_id' => $this->workspaceField(),
                'text' => Field::text('Words', 'Looked for in the name and description.', 'launch'),
                'assignee' => Field::advanced(Field::text('Assigned to', 'me, or a user id.')),
                'project_id' => Field::advanced($this->projectField()),
                'status' => Field::advanced(Field::select('Show', ['any' => 'All tasks', 'open' => 'Not completed', 'done' => 'Completed'], null, 'any')),
                'limit' => Field::integer('Max results', null, 25, 1, 100),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $status = Cast::string($config['status'] ?? 'any');
        $tasks = $this->asana($context, $config, 'GET', '/workspaces/'.$this->workspace($context, $config).'/tasks/search', [
            'text' => filled($config['text'] ?? null) ? trim(Cast::string($config['text'])) : null,
            'assignee.any' => filled($config['assignee'] ?? null) ? $this->person($config['assignee']) : null,
            'projects.any' => filled($config['project_id'] ?? null) ? $this->gid($config, 'project_id', 'The project') : null,
            'completed' => in_array($status, ['open', 'done'], true) ? $status === 'done' : null,
            'sort_by' => 'modified_at',
            'limit' => $this->limit($config, 25, 100),
            'opt_fields' => self::TASK_FIELDS,
        ]);
        $found = array_values(array_filter((array) ($tasks['data'] ?? []), is_array(...)));

        return ['tasks' => array_map($this->shapeTask(...), Cast::rows($found)), 'count' => count($found)];
    }
}
