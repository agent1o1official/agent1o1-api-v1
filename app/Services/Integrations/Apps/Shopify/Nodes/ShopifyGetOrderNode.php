<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_get_order', category: 'shopify')]
class ShopifyGetOrderNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Get Order';
    }

    public function description(): string
    {
        return 'Reads one order with its items, customer, addresses and totals.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['order_id'],
            'properties' => [
                ...$this->credentialFields(),
                'order_id' => Field::text('Order ID', 'The number in the order\'s admin link, not the #1001 name.', '450789469'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return Cast::array($this->shopify($context, $config, 'GET', "/orders/{$this->shopifyId($config, 'order_id', 'order id')}.json")['order']);
    }
}
