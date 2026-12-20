<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Brevo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brevo_get_account', category: 'brevo')]
class BrevoGetAccountNode extends AbstractBrevoNode
{
    public function name(): string
    {
        return 'Brevo: Get Account';
    }

    public function description(): string
    {
        return 'Gets the Brevo account: its company, plan and credits.';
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
        $account = (array) $this->brevo($context, $config, 'GET', '/account');

        return [
            'email' => $account['email'] ?? null,
            'company' => data_get($account, 'companyName') ?? data_get($account, 'organization.name'),
            'first_name' => $account['firstName'] ?? null,
            'last_name' => $account['lastName'] ?? null,
            'plans' => array_values(array_map(fn (array $plan): array => ['type' => $plan['type'] ?? null, 'credits' => $plan['credits'] ?? null], array_filter((array) ($account['plan'] ?? []), is_array(...)))),
        ];
    }
}
