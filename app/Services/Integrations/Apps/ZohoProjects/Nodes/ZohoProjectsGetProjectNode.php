<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoProjects\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_projects_get_project', category: 'zoho_projects')]
class ZohoProjectsGetProjectNode extends AbstractZohoProjectsNode
{
    public function name(): string
    {
        return 'Zoho Projects: Get Project';
    }

    public function description(): string
    {
        return 'Reads a project. Says whether it exists.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'project_id', 'The project');
        $response = $this->projectsResponse($context, $config, 'GET', "/projects/{$id}");

        if ($response->status() === 404) {
            return ['found' => false, 'id' => $id];
        }

        $this->assertOk($response);

        return [...$this->shapeProject(Cast::array($response->json('projects.0') ?? $response->json())), 'found' => true];
    }
}
