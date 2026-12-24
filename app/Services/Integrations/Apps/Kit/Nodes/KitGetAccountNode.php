<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_get_account', category: 'kit')]
class KitGetAccountNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Get Account';
    }

    public function description(): string
    {
        return 'Gets the Kit account: its name, plan and primary email.';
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
        $account = (array) $this->kit($context, $config, 'GET', '/account');

        return ['name' => data_get($account, 'account.name'), 'plan' => data_get($account, 'account.plan_type'), 'primary_email' => data_get($account, 'account.primary_email_address'), 'user_email' => data_get($account, 'user.email')];
    }
}
