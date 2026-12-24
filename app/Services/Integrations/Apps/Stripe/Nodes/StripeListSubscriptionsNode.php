<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_list_subscriptions', category: 'stripe')]
class StripeListSubscriptionsNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: List Subscriptions';
    }

    public function description(): string
    {
        return 'Lists subscriptions, newest first. Cancelled ones are left out unless you ask for them.';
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
                'customer_id' => Field::dynamic('Customer', 'stripe.customers', null, 'cus_...'),
                'price_id' => Field::advanced(Field::dynamic('Price', 'stripe.prices', null, 'price_...')),
                'status' => Field::select('Status', ['' => 'Not cancelled', 'all' => 'All', 'active' => 'Active', 'trialing' => 'Trialing', 'past_due' => 'Past due', 'unpaid' => 'Unpaid', 'canceled' => 'Cancelled', 'incomplete' => 'Incomplete', 'paused' => 'Paused']),
                'since' => Field::advanced(Field::datetime('Created after', 'Only records created at or after this time.')),
                'until' => Field::advanced(Field::datetime('Created before', 'Only records created at or before this time.')),
                'limit' => Field::integer('Max results', null, 25, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->listOutput($context, $config, '/subscriptions', 'subscriptions', [
            'customer' => $this->optionalId($config, 'customer_id', 'cus', 'customer id'),
            'price' => $this->optionalId($config, 'price_id', 'price', 'price id'),
            'status' => filled($config['status'] ?? null) ? Cast::string($config['status']) : null,
            'created' => $this->createdRange($config),
        ]);
    }
}
