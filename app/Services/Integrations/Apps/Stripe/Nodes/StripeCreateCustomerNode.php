<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_create_customer', category: 'stripe')]
class StripeCreateCustomerNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Create Customer';
    }

    public function description(): string
    {
        return 'Creates a customer.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                ...$this->credentialFields(),
                'email' => Field::text('Email', null, 'ada@example.com'),
                'name' => Field::text('Name', null, 'Ada Lovelace'),
                'phone' => Field::advanced(Field::text('Phone')),
                'description' => Field::advanced(Field::text('Description')),
                'metadata' => Field::advanced(Field::keyValue('Metadata', 'Your own notes on the record, such as an order id.')),
                'idempotency_key' => $this->idempotencyField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->stripe($context, $config, 'POST', '/customers', [
            ...$this->filled($config, ['email', 'name', 'phone', 'description']),
            'metadata' => $this->metadata($config),
        ], $this->idempotencyKey($context, $config));
    }
}
