<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoProjects\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_projects_list_bugs', category: 'zoho_projects')]
class ZohoProjectsListBugsNode extends AbstractZohoProjectsNode
{
    public function name(): string
    {
        return 'Zoho Projects: List Bugs';
    }

    public function description(): string
    {
        return 'Lists the bugs (issues) of one project, or of the whole portal, newest first.';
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
                'project_id' => Field::advanced($this->projectField()),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $project = $this->optionalId($config, 'project_id', 'The project');
        $bugs = $this->listAll($context, $config, $project === null ? '/issues' : "/projects/{$project}/issues", 'issues', ['sort_by' => 'DESC(created_time)'], $this->limit($config, 50));

        return ['bugs' => array_map($this->shapeBug(...), $bugs), 'count' => count($bugs)];
    }
}
