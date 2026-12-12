<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'typeform_rename_workspace', category: 'typeform')]
class TypeformRenameWorkspaceNode extends AbstractTypeformNode
{
    public function name(): string
    {
        return 'Typeform: Rename Workspace';
    }

    public function description(): string
    {
        return 'Renames a workspace.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['workspace_id', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'workspace_id' => Field::dynamic('Workspace', 'typeform.workspaces', null, 'Marketing'),
                'name' => Field::text('New name'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = rawurlencode($this->requiredString($config, 'workspace_id', 'The workspace'));
        $name = $this->requiredString($config, 'name', 'The new name');

        $this->typeform($context, $config, 'PATCH', "/workspaces/{$id}", [['op' => 'replace', 'path' => '/name', 'value' => $name]]);

        return ['id' => rawurldecode($id), 'name' => $name];
    }
}
