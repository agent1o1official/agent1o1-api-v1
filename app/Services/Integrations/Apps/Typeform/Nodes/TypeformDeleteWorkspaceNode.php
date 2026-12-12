<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'typeform_delete_workspace', category: 'typeform')]
class TypeformDeleteWorkspaceNode extends AbstractTypeformNode
{
    public function name(): string
    {
        return 'Typeform: Delete Workspace';
    }

    public function description(): string
    {
        return 'Deletes an empty workspace.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['workspace_id'],
            'properties' => [
                ...$this->credentialFields(),
                'workspace_id' => Field::dynamic('Workspace', 'typeform.workspaces', 'It must have no forms in it.', 'Marketing'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->requiredString($config, 'workspace_id', 'The workspace');

        $this->typeform($context, $config, 'DELETE', '/workspaces/'.rawurlencode($id));

        return ['deleted' => true, 'workspace_id' => $id];
    }
}
