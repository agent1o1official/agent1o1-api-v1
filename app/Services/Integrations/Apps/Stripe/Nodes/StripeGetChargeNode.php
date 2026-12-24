<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_get_charge', category: 'stripe')]
class StripeGetChargeNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Get Charge';
    }

    public function description(): string
    {
        return 'Reads one charge.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['charge_id'],
            'properties' => [
                ...$this->credentialFields(),
                'charge_id' => Field::text('Charge ID', null, 'ch_...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->stripe($context, $config, 'GET', '/charges/'.$this->stripeId($config, 'charge_id', 'ch', 'charge id'));
    }
}
