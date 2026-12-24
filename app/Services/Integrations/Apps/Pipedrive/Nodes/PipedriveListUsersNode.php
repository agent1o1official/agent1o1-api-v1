<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_list_users', category: 'pipedrive')]
class PipedriveListUsersNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: List Users';
    }

    public function description(): string
    {
        return 'Lists the people in the Pipedrive account, to assign records to.';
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
        $found = (array) ($this->pipedrive($context, $config, 'GET', '/users')['data'] ?? []);
        $users = array_values(array_filter($found, is_array(...)));

        return ['users' => array_map(fn (array $user): array => ['id' => $user['id'] ?? null, 'name' => $user['name'] ?? null, 'email' => $user['email'] ?? null, 'active' => (bool) ($user['active_flag'] ?? false)], $users), 'count' => count($users)];
    }
}
