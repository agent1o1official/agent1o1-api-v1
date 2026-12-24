<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_get_me', category: 'zoho')]
class ZohoGetMeNode extends AbstractZohoNode
{
    public function name(): string
    {
        return 'Zoho CRM: Get Me';
    }

    public function description(): string
    {
        return 'Reads the connected Zoho CRM user. Checks the connection works.';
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
        $user = Cast::array(data_get($this->zoho($context, $config, 'GET', '/users', ['type' => 'CurrentUser']), 'users.0'));

        return ['id' => isset($user['id']) ? Cast::string($user['id']) : null, 'name' => $user['full_name'] ?? null, 'email' => $user['email'] ?? null, 'role' => data_get($user, 'role.name'), 'profile' => data_get($user, 'profile.name')];
    }
}
