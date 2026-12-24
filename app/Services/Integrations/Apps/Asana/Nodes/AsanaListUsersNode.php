<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_list_users', category: 'asana')]
class AsanaListUsersNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: List Users';
    }

    public function description(): string
    {
        return 'Lists the people in a workspace.';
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
                'workspace_id' => $this->workspaceField(),
                'limit' => Field::integer('Max results', null, 100, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $users = $this->listAll($context, $config, '/users', ['workspace' => $this->workspace($context, $config), 'opt_fields' => 'name,email'], $this->limit($config, 100));

        return ['users' => array_map(fn (array $user): array => ['id' => $user['gid'] ?? null, 'name' => $user['name'] ?? null, 'email' => $user['email'] ?? null], $users), 'count' => count($users)];
    }
}
