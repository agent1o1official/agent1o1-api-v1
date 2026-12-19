<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_cancel_payment_intent', category: 'stripe')]
class StripeCancelPaymentIntentNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Cancel Payment Intent';
    }

    public function description(): string
    {
        return 'Cancels a payment that has not been paid yet.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['payment_intent_id'],
            'properties' => [
                ...$this->credentialFields(),
                'payment_intent_id' => Field::text('Payment intent ID', null, 'pi_...'),
                'reason' => Field::select('Reason', ['duplicate' => 'Duplicate', 'fraudulent' => 'Fraudulent', 'requested_by_customer' => 'Requested by customer', 'abandoned' => 'Abandoned']),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $reason = Cast::string($config['reason'] ?? '');

        return $this->stripe($context, $config, 'POST', '/payment_intents/'.$this->stripeId($config, 'payment_intent_id', 'pi', 'payment intent id').'/cancel', [
            'cancellation_reason' => $reason !== '' ? $reason : null,
        ]);
    }
}
