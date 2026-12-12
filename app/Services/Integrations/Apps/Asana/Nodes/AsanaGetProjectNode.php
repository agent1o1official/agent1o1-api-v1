<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_get_project', category: 'asana')]
class AsanaGetProjectNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: Get Project';
    }

    public function description(): string
    {
        return 'Reads a project with its sections.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['project_id'],
            'properties' => [
                ...$this->credentialFields(),
                'workspace_id' => $this->workspaceField(),
                'project_id' => $this->projectField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->gid($config, 'project_id', 'The project');
        $project = (array) $this->asana($context, $config, 'GET', "/projects/{$id}", ['opt_fields' => 'name,notes,archived,color,permalink_url,owner.name,due_on,current_status.title'])['data'];
        $sections = $this->listAll($context, $config, "/projects/{$id}/sections", ['opt_fields' => 'name'], 100);

        return ['id' => $project['gid'] ?? $id, 'name' => $project['name'] ?? null, 'notes' => $project['notes'] ?? null, 'archived' => (bool) ($project['archived'] ?? false), 'url' => $project['permalink_url'] ?? null, 'owner' => data_get($project, 'owner.name'), 'due_on' => $project['due_on'] ?? null, 'status' => data_get($project, 'current_status.title'), 'sections' => array_map(fn (array $section): array => ['id' => $section['gid'] ?? null, 'name' => $section['name'] ?? null], $sections)];
    }
}
