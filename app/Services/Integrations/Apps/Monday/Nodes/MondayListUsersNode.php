<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'monday_list_users', category: 'monday')]
class MondayListUsersNode extends AbstractMondayNode
{
    public function name(): string
    {
        return 'monday.com: List Users';
    }

    public function description(): string
    {
        return 'Lists the people in the account, to assign items to.';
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
                'limit' => Field::integer('Max results', null, 100, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $users = array_values(array_filter((array) ($this->monday($context, $config, 'query ($limit: Int) { users(limit: $limit, kind: non_guests) { id name email title } }', ['limit' => $this->limit($config, 100, 500)])['users'] ?? []), is_array(...)));

        return ['users' => array_map(fn (array $user): array => ['id' => isset($user['id']) ? Cast::string($user['id']) : null, 'name' => $user['name'] ?? null, 'email' => $user['email'] ?? null, 'title' => $user['title'] ?? null], $users), 'count' => count($users)];
    }
}
