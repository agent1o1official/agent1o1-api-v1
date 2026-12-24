<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_cancel_subscription', category: 'stripe')]
class StripeCancelSubscriptionNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Cancel Subscription';
    }

    public function description(): string
    {
        return 'Cancels a subscription now, or when the period the customer paid for ends.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['subscription_id'],
            'properties' => [
                ...$this->credentialFields(),
                'subscription_id' => Field::dynamic('Subscription', 'stripe.subscriptions', null, 'sub_...'),
                'when' => Field::select('When', ['period_end' => 'At the end of the period', 'now' => 'Right now'], null, 'period_end'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $subscription = $this->stripeId($config, 'subscription_id', 'sub', 'subscription id');

        if (Cast::string($config['when'] ?? 'period_end') === 'now') {
            return $this->stripe($context, $config, 'DELETE', "/subscriptions/{$subscription}");
        }

        return $this->stripe($context, $config, 'POST', "/subscriptions/{$subscription}", ['cancel_at_period_end' => true]);
    }
}
