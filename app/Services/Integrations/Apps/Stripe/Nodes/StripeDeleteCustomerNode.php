<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_delete_customer', category: 'stripe')]
class StripeDeleteCustomerNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Delete Customer';
    }

    public function description(): string
    {
        return 'Deletes a customer and cancels their subscriptions. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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
        $customer = $this->stripeId($config, 'customer_id', 'cus', 'customer id');
        $result = $this->stripe($context, $config, 'DELETE', "/customers/{$customer}");

        return ['deleted' => (bool) ($result['deleted'] ?? false), 'customer_id' => $customer];
    }
}
