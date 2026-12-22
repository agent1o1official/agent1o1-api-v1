<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'stripe_create_payment_link', category: 'stripe')]
class StripeCreatePaymentLinkNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Create Payment Link';
    }

    public function description(): string
    {
        return 'Makes a link that can be shared to take payment for one or more prices.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['line_items'],
            'properties' => [
                ...$this->credentialFields(),
                'line_items' => Field::json('Line items', 'A list of {"price": "price_...", "quantity": 1}.', 'array'),
                'metadata' => Field::advanced(Field::keyValue('Metadata', 'Your own notes on the record, such as an order id.')),
                'idempotency_key' => $this->idempotencyField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->stripe($context, $config, 'POST', '/payment_links', [
            'line_items' => $this->lineItems($config),
            'metadata' => $this->metadata($config),
        ], $this->idempotencyKey($context, $config));
    }

    /**
     * @param  array<string, mixed>  $config
     *
     * @return list<array{price: string, quantity: int}>
     */
    private function lineItems(array $config): array
    {
        $items = $this->decoded($config['line_items'] ?? null, 'The line items') ?? [];
        $lines = [];

        foreach (array_values(array_filter($items, is_array(...))) as $item) {
            $lines[] = ['price' => $this->stripeId(Cast::array($item), 'price', 'price', 'price id'), 'quantity' => max(1, Cast::int($item['quantity'] ?? 1))];
        }

        return $lines !== [] ? $lines : throw new InvalidArgumentException('Add at least one line item with a price.');
    }
}
