<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_get_checkout_session', category: 'stripe')]
class StripeGetCheckoutSessionNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Get Checkout Session';
    }

    public function description(): string
    {
        return 'Reads a Checkout session, with its payment status.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['session_id'],
            'properties' => [
                ...$this->credentialFields(),
                'session_id' => Field::text('Session ID', null, 'cs_...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->stripe($context, $config, 'GET', '/checkout/sessions/'.$this->stripeId($config, 'session_id', 'cs', 'checkout session id'));
    }
}
