<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_get_payment_intent', category: 'stripe')]
class StripeGetPaymentIntentNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Get Payment Intent';
    }

    public function description(): string
    {
        return 'Reads one payment, with its status.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['payment_intent_id'],
            'properties' => [
                ...$this->credentialFields(),
                'payment_intent_id' => Field::text('Payment intent ID', null, 'pi_...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->stripe($context, $config, 'GET', '/payment_intents/'.$this->stripeId($config, 'payment_intent_id', 'pi', 'payment intent id'));
    }
}
