<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_create_product', category: 'shopify')]
class ShopifyCreateProductNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Create Product';
    }

    public function description(): string
    {
        return 'Creates a product, with one variant or several.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['title'],
            'properties' => [
                ...$this->credentialFields(),
                'title' => Field::text('Title', null, 'Cotton t-shirt'),
                'body_html' => Field::textarea('Description', 'HTML is allowed.'),
                'vendor' => Field::text('Vendor'),
                'product_type' => Field::text('Product type'),
                'status' => Field::select('Status', ['' => 'Leave as it is', 'active' => 'Active', 'draft' => 'Draft', 'archived' => 'Archived']),
                'tags' => Field::advanced(Field::list('Tags')),
                'price' => Field::text('Price', 'For a product with one variant.', '19.99'),
                'sku' => Field::text('SKU'),
                'variants' => Field::advanced(Field::json('Variants', 'A list of {"price": "19.99", "sku": "TS-S", "option1": "Small"}. Replaces the price and SKU above.', 'array')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $variants = array_values(array_filter($this->decoded($config['variants'] ?? null, 'The variants') ?? [], is_array(...)));

        if ($variants === [] && filled($config['price'] ?? null)) {
            $variants = [array_filter(['price' => $this->price($config, 'price', 'The price'), 'sku' => filled($config['sku'] ?? null) ? Cast::string($config['sku']) : null])];
        }

        foreach ($variants as $index => $variant) {
            $variants[$index] = isset($variant['price']) ? [...$variant, 'price' => $this->price(Cast::array($variant), 'price', 'The price')] : $variant;
        }

        return Cast::array($this->shopify($context, $config, 'POST', '/products.json', ['product' => [
            ...$this->filled($config, ['title', 'body_html', 'vendor', 'product_type', 'status']),
            'title' => $this->requiredString($config, 'title', 'The title'),
            'tags' => $this->tags($config),
            'variants' => $variants !== [] ? $variants : null,
        ]])['product']);
    }
}
