<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_list_projects', category: 'asana')]
class AsanaListProjectsNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: List Projects';
    }

    public function description(): string
    {
        return 'Lists the projects of a workspace.';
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
                'include_archived' => Field::advanced(Field::boolean('Include archived projects', null, false)),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $projects = $this->listAll($context, $config, '/projects', ['workspace' => $this->workspace($context, $config), 'archived' => (bool) ($config['include_archived'] ?? false) ? null : false, 'opt_fields' => 'name,notes,archived,color,permalink_url,owner.name,due_on'], $this->limit($config, 50));

        return ['projects' => array_map(fn (array $project): array => ['id' => $project['gid'] ?? null, 'name' => $project['name'] ?? null, 'notes' => $project['notes'] ?? null, 'archived' => (bool) ($project['archived'] ?? false), 'color' => $project['color'] ?? null, 'url' => $project['permalink_url'] ?? null, 'owner' => data_get($project, 'owner.name'), 'due_on' => $project['due_on'] ?? null], $projects), 'count' => count($projects)];
    }
}
