<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_list_users', category: 'zoho')]
class ZohoListUsersNode extends AbstractZohoNode
{
    public function name(): string
    {
        return 'Zoho CRM: List Users';
    }

    public function description(): string
    {
        return 'Lists the active users, to assign records to.';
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
        $users = array_values(array_filter((array) ($this->zoho($context, $config, 'GET', '/users', ['type' => 'ActiveUsers'])['users'] ?? []), is_array(...)));

        return ['users' => array_map(fn (array $user): array => ['id' => isset($user['id']) ? Cast::string($user['id']) : null, 'name' => $user['full_name'] ?? null, 'email' => $user['email'] ?? null, 'role' => data_get($user, 'role.name')], $users), 'count' => count($users)];
    }
}
