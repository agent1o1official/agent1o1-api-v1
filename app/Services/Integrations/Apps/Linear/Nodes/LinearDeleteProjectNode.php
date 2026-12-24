<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_delete_project', category: 'linear')]
class LinearDeleteProjectNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Delete Project';
    }

    public function description(): string
    {
        return 'Deletes a project. Its issues stay, without a project.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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

        $this->assertSucceeded($this->graphql($context, $config, 'mutation($id: String!) { projectDelete(id: $id) { success } }', ['id' => $id]), 'projectDelete', 'delete the project');

        return ['deleted' => true, 'id' => $id];
    }
}
