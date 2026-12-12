<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_list_payment_intents', category: 'stripe')]
class StripeListPaymentIntentsNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: List Payment Intents';
    }

    public function description(): string
    {
        return 'Lists payments, newest first.';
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
                'customer_id' => Field::dynamic('Customer', 'stripe.customers', 'Only this customer\'s payments.', 'cus_...'),
                'since' => Field::advanced(Field::datetime('Created after', 'Only records created at or after this time.')),
                'until' => Field::advanced(Field::datetime('Created before', 'Only records created at or before this time.')),
                'limit' => Field::integer('Max results', null, 25, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->listOutput($context, $config, '/payment_intents', 'payment_intents', [
            'customer' => $this->optionalId($config, 'customer_id', 'cus', 'customer id'),
            'created' => $this->createdRange($config),
        ]);
    }
}
