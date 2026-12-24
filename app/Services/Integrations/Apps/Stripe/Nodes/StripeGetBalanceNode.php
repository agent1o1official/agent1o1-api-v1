<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_get_balance', category: 'stripe')]
class StripeGetBalanceNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Get Balance';
    }

    public function description(): string
    {
        return 'Reads the account balance: what is available to pay out and what is still pending, per currency.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                ...$this->credentialFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $balance = $this->stripe($context, $config, 'GET', '/balance');

        return ['available' => $balance['available'] ?? [], 'pending' => $balance['pending'] ?? [], 'livemode' => $balance['livemode'] ?? null];
    }
}
