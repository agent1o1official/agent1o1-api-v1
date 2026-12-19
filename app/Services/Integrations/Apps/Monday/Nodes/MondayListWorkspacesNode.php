<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'monday_list_workspaces', category: 'monday')]
class MondayListWorkspacesNode extends AbstractMondayNode
{
    public function name(): string
    {
        return 'monday.com: List Workspaces';
    }

    public function description(): string
    {
        return 'Lists the workspaces the user can see.';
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
        $workspaces = array_values(array_filter((array) ($this->monday($context, $config, '{ workspaces(limit: 100) { id name kind } }')['workspaces'] ?? []), is_array(...)));

        return ['workspaces' => array_map(fn (array $workspace): array => ['id' => isset($workspace['id']) ? Cast::string($workspace['id']) : null, 'name' => $workspace['name'] ?? null, 'kind' => $workspace['kind'] ?? null], $workspaces), 'count' => count($workspaces)];
    }
}
