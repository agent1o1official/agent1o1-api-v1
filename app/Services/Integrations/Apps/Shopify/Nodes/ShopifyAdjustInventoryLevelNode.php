<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'shopify_adjust_inventory_level', category: 'shopify')]
class ShopifyAdjustInventoryLevelNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Adjust Inventory Level';
    }

    public function description(): string
    {
        return 'Adds to or takes from the stock of an item at a location (use a negative number to take).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['inventory_item_id', 'location_id', 'adjustment'],
            'properties' => [
                ...$this->credentialFields(),
                'inventory_item_id' => Field::text('Inventory item ID', 'The variant\'s inventory_item_id.', '808950810'),
                'location_id' => Field::dynamic('Location', 'shopify.locations', null, '905684977'),
                'adjustment' => Field::integer('Change', 'Plus to add stock, minus to remove it.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        if (! is_numeric($config['adjustment'] ?? null) || Cast::int($config['adjustment']) === 0) {
            throw new InvalidArgumentException('The change is a whole number other than zero.');
        }

        return Cast::array($this->shopify($context, $config, 'POST', '/inventory_levels/adjust.json', [
            'location_id' => Cast::int($this->shopifyId($config, 'location_id', 'location id')),
            'inventory_item_id' => Cast::int($this->shopifyId($config, 'inventory_item_id', 'inventory item id')),
            'available_adjustment' => Cast::int($config['adjustment']),
        ])['inventory_level']);
    }
}
