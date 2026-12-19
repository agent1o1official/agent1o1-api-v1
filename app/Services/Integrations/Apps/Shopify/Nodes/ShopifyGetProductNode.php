<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_get_product', category: 'shopify')]
class ShopifyGetProductNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Get Product';
    }

    public function description(): string
    {
        return 'Reads one product with its variants, options and images.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['product_id'],
            'properties' => [
                ...$this->credentialFields(),
                'product_id' => Field::dynamic('Product', 'shopify.products', null, '632910392'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return Cast::array($this->shopify($context, $config, 'GET', "/products/{$this->shopifyId($config, 'product_id', 'product id')}.json")['product']);
    }
}
