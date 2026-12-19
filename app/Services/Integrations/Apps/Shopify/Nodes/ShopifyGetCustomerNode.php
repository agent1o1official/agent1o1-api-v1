<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_get_customer', category: 'shopify')]
class ShopifyGetCustomerNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Get Customer';
    }

    public function description(): string
    {
        return 'Reads one customer with their addresses, tags and order totals.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return Cast::array($this->shopify($context, $config, 'GET', "/customers/{$this->shopifyId($config, 'customer_id', 'customer id')}.json")['customer']);
    }
}
