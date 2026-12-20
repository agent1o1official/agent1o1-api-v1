<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'clickup_list_workspaces', category: 'clickup')]
class ClickUpListWorkspacesNode extends AbstractClickUpNode
{
    public function name(): string
    {
        return 'ClickUp: List Workspaces';
    }

    public function description(): string
    {
        return 'Lists the workspaces the user belongs to, with their members.';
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
        $teams = array_values(array_filter((array) ($this->clickup($context, $config, 'GET', '/team')['teams'] ?? []), is_array(...)));

        return ['workspaces' => array_map(fn (array $team): array => ['id' => data_get($team, 'id'), 'name' => data_get($team, 'name'), 'members' => array_values(array_filter(array_map(fn (mixed $member): ?array => is_array($member) && isset($member['user']) ? ['id' => data_get($member, 'user.id'), 'name' => data_get($member, 'user.username'), 'email' => data_get($member, 'user.email')] : null, (array) (data_get($team, 'members') ?? []))))], $teams), 'count' => count($teams)];
    }
}
