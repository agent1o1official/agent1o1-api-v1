<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoProjects\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_projects_list_users', category: 'zoho_projects')]
class ZohoProjectsListUsersNode extends AbstractZohoProjectsNode
{
    public function name(): string
    {
        return 'Zoho Projects: List Users';
    }

    public function description(): string
    {
        return 'Lists the people in the portal, and checks the connection works.';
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
        $users = $this->listAll($context, $config, '/users', 'users', [], 200);

        return ['users' => array_map(fn (array $user): array => ['id' => isset($user['id']) ? Cast::string($user['id']) : null, 'name' => $user['name'] ?? null, 'email' => $user['email'] ?? null, 'role' => data_get($user, 'role.name') ?? $user['role'] ?? null, 'active' => ($user['status'] ?? 'active') !== 'inactive'], $users), 'count' => count($users)];
    }
}
