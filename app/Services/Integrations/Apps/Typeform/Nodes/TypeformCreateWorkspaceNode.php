<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'typeform_create_workspace', category: 'typeform')]
class TypeformCreateWorkspaceNode extends AbstractTypeformNode
{
    public function name(): string
    {
        return 'Typeform: Create Workspace';
    }

    public function description(): string
    {
        return 'Creates a workspace to keep forms in.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Name', null, 'Marketing'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $workspace = (array) $this->typeform($context, $config, 'POST', '/workspaces', ['name' => $this->requiredString($config, 'name', 'The name')]);

        return ['id' => $workspace['id'] ?? null, 'name' => $workspace['name'] ?? null];
    }
}
