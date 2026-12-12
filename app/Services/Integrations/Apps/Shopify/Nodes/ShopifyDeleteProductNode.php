<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_delete_product', category: 'shopify')]
class ShopifyDeleteProductNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Delete Product';
    }

    public function description(): string
    {
        return 'Deletes a product and its variants. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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
        $id = $this->shopifyId($config, 'product_id', 'product id');
        $this->shopify($context, $config, 'DELETE', "/products/{$id}.json");

        return ['deleted' => true, 'product_id' => $id];
    }
}
