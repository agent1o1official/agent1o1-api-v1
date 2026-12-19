<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_close_order', category: 'shopify')]
class ShopifyCloseOrderNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Close Order';
    }

    public function description(): string
    {
        return 'Closes an order that is complete.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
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
        return Cast::array($this->shopify($context, $config, 'POST', "/orders/{$this->shopifyId($config, 'order_id', 'order id')}/close.json", [])['order']);
    }
}
