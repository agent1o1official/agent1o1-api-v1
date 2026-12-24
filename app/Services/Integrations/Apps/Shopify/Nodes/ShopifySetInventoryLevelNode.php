<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'shopify_set_inventory_level', category: 'shopify')]
class ShopifySetInventoryLevelNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Set Inventory Level';
    }

    public function description(): string
    {
        return 'Sets how many of an item are in stock at a location.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['inventory_item_id', 'location_id', 'available'],
            'properties' => [
                ...$this->credentialFields(),
                'inventory_item_id' => Field::text('Inventory item ID', 'The variant\'s inventory_item_id.', '808950810'),
                'location_id' => Field::dynamic('Location', 'shopify.locations', null, '905684977'),
                'available' => Field::integer('In stock', null, null, 0),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        if (! is_numeric($config['available'] ?? null) || Cast::int($config['available']) < 0) {
            throw new InvalidArgumentException('The stock is a whole number, zero or more.');
        }

        return Cast::array($this->shopify($context, $config, 'POST', '/inventory_levels/set.json', [
            'location_id' => Cast::int($this->shopifyId($config, 'location_id', 'location id')),
            'inventory_item_id' => Cast::int($this->shopifyId($config, 'inventory_item_id', 'inventory item id')),
            'available' => Cast::int($config['available']),
        ])['inventory_level']);
    }
}
