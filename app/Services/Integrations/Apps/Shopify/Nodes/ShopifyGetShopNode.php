<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_get_shop', category: 'shopify')]
class ShopifyGetShopNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Get Shop';
    }

    public function description(): string
    {
        return 'Reads the store\'s name, currency, plan and time zone.';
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
        return Cast::array($this->shopify($context, $config, 'GET', '/shop.json')['shop']);
    }
}
