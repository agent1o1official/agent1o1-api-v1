<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_list_locations', category: 'shopify')]
class ShopifyListLocationsNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: List Locations';
    }

    public function description(): string
    {
        return 'Lists the places the store keeps stock.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                ...$this->credentialFields(),

            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $locations = array_values(array_filter((array) ($this->shopify($context, $config, 'GET', '/locations.json')['locations'] ?? []), is_array(...)));

        return ['locations' => $locations, 'count' => count($locations)];
    }
}
