<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'linear_get_project', category: 'linear')]
class LinearGetProjectNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Get Project';
    }

    public function description(): string
    {
        return 'Gets one project, with its status, dates, lead and teams.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['project'],
            'properties' => [
                ...$this->credentialFields(),
                'project' => Field::dynamic('Project', 'linear.projects', 'Pick a project, or give its name or id.', 'Website relaunch'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->resolveId($context, $config, 'project', $this->requiredString($config, 'project', 'The project'));

        $project = $this->graphql($context, $config, 'query($id: String!) { project(id: $id) { '.self::PROJECT_FIELDS.' } }', ['id' => $id])['project'] ?? null;

        return is_array($project) ? $this->shapeProject(Cast::array($project)) : throw new RuntimeException('Linear has no such project.');
    }
}
