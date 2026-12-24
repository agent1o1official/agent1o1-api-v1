<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoProjects\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_projects_list_projects', category: 'zoho_projects')]
class ZohoProjectsListProjectsNode extends AbstractZohoProjectsNode
{
    public function name(): string
    {
        return 'Zoho Projects: List Projects';
    }

    public function description(): string
    {
        return 'Lists the projects of the portal.';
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
                'status' => Field::advanced(Field::select('Status', ['active' => 'Active', 'archived' => 'Archived', 'template' => 'Template'], null, 'active')),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $projects = $this->listAll($context, $config, '/projects', 'projects', ['status' => in_array($config['status'] ?? null, ['active', 'archived', 'template'], true) ? $config['status'] : 'active'], $this->limit($config, 50));

        return ['projects' => array_map($this->shapeProject(...), $projects), 'count' => count($projects)];
    }
}
