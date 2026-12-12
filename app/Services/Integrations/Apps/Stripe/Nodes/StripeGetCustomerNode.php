<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_get_customer', category: 'stripe')]
class StripeGetCustomerNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Get Customer';
    }

    public function description(): string
    {
        return 'Reads one customer.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['customer_id'],
            'properties' => [
                ...$this->credentialFields(),
                'customer_id' => Field::dynamic('Customer', 'stripe.customers', null, 'cus_...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->stripe($context, $config, 'GET', '/customers/'.$this->stripeId($config, 'customer_id', 'cus', 'customer id'));
    }
}
