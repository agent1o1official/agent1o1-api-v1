<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCliq\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_cliq_list_users', category: 'zoho_cliq')]
class ZohoCliqListUsersNode extends AbstractZohoCliqNode
{
    public function name(): string
    {
        return 'Zoho Cliq: List Users';
    }

    public function description(): string
    {
        return 'Lists the people in the organization.';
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
                'limit' => Field::integer('Max results', null, 50, 1, 200),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $users = (array) ($this->cliq($context, $config, 'GET', '/users', ['limit' => $this->limit($config, 50)])['users'] ?? []);

        return ['users' => array_map(fn (array $user): array => ['id' => isset($user['id']) ? Cast::string($user['id']) : null, 'name' => $user['name'] ?? trim(Cast::string($user['first_name'] ?? '').' '.Cast::string($user['last_name'] ?? '')) ?: null, 'email' => $user['email_id'] ?? $user['email'] ?? null, 'status' => $user['status'] ?? null], array_values(array_filter($users, is_array(...)))), 'count' => count($users)];
    }
}
