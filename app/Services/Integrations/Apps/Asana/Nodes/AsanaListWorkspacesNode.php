<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_list_workspaces', category: 'asana')]
class AsanaListWorkspacesNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: List Workspaces';
    }

    public function description(): string
    {
        return 'Lists the workspaces and organisations the user belongs to.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $workspaces = $this->listAll($context, $config, '/workspaces', ['opt_fields' => 'name,is_organization'], 100);

        return ['workspaces' => array_map(fn (array $workspace): array => ['id' => $workspace['gid'] ?? null, 'name' => $workspace['name'] ?? null, 'organization' => (bool) ($workspace['is_organization'] ?? false)], $workspaces), 'count' => count($workspaces)];
    }
}
