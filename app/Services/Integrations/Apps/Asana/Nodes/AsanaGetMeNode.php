<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Asana\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'asana_get_me', category: 'asana')]
class AsanaGetMeNode extends AbstractAsanaNode
{
    public function name(): string
    {
        return 'Asana: Get Me';
    }

    public function description(): string
    {
        return 'Reads the connected Asana user and their workspaces. Checks the connection works.';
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
        $me = (array) $this->asana($context, $config, 'GET', '/users/me', ['opt_fields' => 'name,email,workspaces.name'])['data'];

        return ['id' => $me['gid'] ?? null, 'name' => $me['name'] ?? null, 'email' => $me['email'] ?? null, 'workspaces' => array_values(array_map(fn (array $workspace): array => ['id' => $workspace['gid'] ?? null, 'name' => $workspace['name'] ?? null], array_filter((array) ($me['workspaces'] ?? []), is_array(...))))];
    }
}
