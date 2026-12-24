<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_get_subscription', category: 'stripe')]
class StripeGetSubscriptionNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Get Subscription';
    }

    public function description(): string
    {
        return 'Reads one subscription.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['subscription_id'],
            'properties' => [
                ...$this->credentialFields(),
                'subscription_id' => Field::dynamic('Subscription', 'stripe.subscriptions', null, 'sub_...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->stripe($context, $config, 'GET', '/subscriptions/'.$this->stripeId($config, 'subscription_id', 'sub', 'subscription id'));
    }
}
