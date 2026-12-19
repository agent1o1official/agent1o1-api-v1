<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_create_draft_order', category: 'shopify')]
class ShopifyCreateDraftOrderNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Create Draft Order';
    }

    public function description(): string
    {
        return 'Creates a draft order (a quote or invoice) that can be sent to the customer to pay.';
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
                'line_items' => Field::json('Line items', 'A list of {"variant_id": 123, "quantity": 1}, or {"title": "Custom", "price": "9.99", "quantity": 1}.', 'array'),
                'customer_id' => Field::dynamic('Customer', 'shopify.customers', null, '207119551'),
                'email' => Field::text('Email', 'For a draft without a customer.'),
                'note' => Field::advanced(Field::text('Note')),
                'tags' => Field::advanced(Field::list('Tags')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $customer = $this->optionalShopifyId($config, 'customer_id', 'customer id');

        return Cast::array($this->shopify($context, $config, 'POST', '/draft_orders.json', ['draft_order' => [
            'line_items' => $this->lineItems($config),
            'customer' => $customer !== null ? ['id' => Cast::int($customer)] : null,
            'email' => $customer === null && filled($config['email'] ?? null) ? trim(Cast::string($config['email'])) : null,
            ...$this->filled($config, ['note']),
            'tags' => $this->tags($config),
        ]])['draft_order']);
    }
}
