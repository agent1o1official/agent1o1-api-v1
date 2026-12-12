<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_list_customer_orders', category: 'shopify')]
class ShopifyListCustomerOrdersNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: List Customer Orders';
    }

    public function description(): string
    {
        return 'Lists a customer\'s orders, newest first.';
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
                'customer_id' => Field::dynamic('Customer', 'shopify.customers', null, '207119551'),
                'limit' => Field::integer('Max results', null, 25, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->listOutput($context, $config, "/customers/{$this->shopifyId($config, 'customer_id', 'customer id')}/orders.json", 'orders', ['status' => 'any']);
    }
}
