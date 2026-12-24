<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoProjects\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_projects_list_milestones', category: 'zoho_projects')]
class ZohoProjectsListMilestonesNode extends AbstractZohoProjectsNode
{
    public function name(): string
    {
        return 'Zoho Projects: List Milestones';
    }

    public function description(): string
    {
        return 'Lists the milestones of a project.';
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
                'project_id' => $this->projectField(),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $project = $this->numericId($config, 'project_id', 'The project');
        $milestones = $this->listAll($context, $config, "/projects/{$project}/milestones", 'milestones', [], $this->limit($config, 50));

        return ['milestones' => array_map($this->shapeMilestone(...), $milestones), 'count' => count($milestones)];
    }
}
