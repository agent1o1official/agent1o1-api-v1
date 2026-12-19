<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_get_payout', category: 'stripe')]
class StripeGetPayoutNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Get Payout';
    }

    public function description(): string
    {
        return 'Reads one payout, with its status and arrival date.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['payout_id'],
            'properties' => [
                ...$this->credentialFields(),
                'payout_id' => Field::text('Payout ID', null, 'po_...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->stripe($context, $config, 'GET', '/payouts/'.$this->stripeId($config, 'payout_id', 'po', 'payout id'));
    }
}
