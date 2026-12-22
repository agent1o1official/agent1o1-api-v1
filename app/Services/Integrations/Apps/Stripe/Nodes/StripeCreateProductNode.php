<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_create_product', category: 'stripe')]
class StripeCreateProductNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Create Product';
    }

    public function description(): string
    {
        return 'Creates a product to put prices on.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Name', null, 'Pro plan'),
                'description' => Field::text('Description'),
                'metadata' => Field::advanced(Field::keyValue('Metadata', 'Your own notes on the record, such as an order id.')),
                'idempotency_key' => $this->idempotencyField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->stripe($context, $config, 'POST', '/products', [
            'name' => $this->requiredString($config, 'name', 'The name'),
            ...$this->filled($config, ['description']),
            'metadata' => $this->metadata($config),
        ], $this->idempotencyKey($context, $config));
    }
}
