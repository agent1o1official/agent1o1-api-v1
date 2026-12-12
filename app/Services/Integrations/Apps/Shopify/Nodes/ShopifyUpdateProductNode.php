<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_update_product', category: 'shopify')]
class ShopifyUpdateProductNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Update Product';
    }

    public function description(): string
    {
        return 'Changes the fields you fill in on a product and leaves the rest as they are.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['product_id'],
            'properties' => [
                ...$this->credentialFields(),
                'product_id' => Field::dynamic('Product', 'shopify.products', null, '632910392'),
                'title' => Field::text('Title', null, 'Cotton t-shirt'),
                'body_html' => Field::textarea('Description', 'HTML is allowed.'),
                'vendor' => Field::text('Vendor'),
                'product_type' => Field::text('Product type'),
                'status' => Field::select('Status', ['' => 'Leave as it is', 'active' => 'Active', 'draft' => 'Draft', 'archived' => 'Archived']),
                'tags' => Field::advanced(Field::list('Tags')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->shopifyId($config, 'product_id', 'product id');

        return Cast::array($this->shopify($context, $config, 'PUT', "/products/{$id}.json", ['product' => [
            ...$this->filled($config, ['title', 'body_html', 'vendor', 'product_type', 'status']),
            'id' => Cast::int($id),
            'tags' => $this->tags($config),
        ]])['product']);
    }
}
