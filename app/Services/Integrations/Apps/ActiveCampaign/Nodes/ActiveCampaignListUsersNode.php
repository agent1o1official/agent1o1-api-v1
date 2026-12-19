<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_list_users', category: 'activecampaign')]
class ActiveCampaignListUsersNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: List Users';
    }

    public function description(): string
    {
        return 'Lists the account\'s users (deal owners).';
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
        $users = $this->listAll($context, $config, '/users', 'users', [], 1000);

        return ['users' => array_map(fn (array $user): array => ['id' => Cast::int($user['id']), 'email' => $user['email'] ?? null, 'first_name' => $user['firstName'] ?? null, 'last_name' => $user['lastName'] ?? null], $users), 'count' => count($users)];
    }
}
