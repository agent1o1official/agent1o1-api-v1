<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_list_webhooks', category: 'shopify')]
class ShopifyListWebhooksNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: List Webhooks';
    }

    public function description(): string
    {
        return 'Lists the webhooks this app has set up on the store.';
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
        $webhooks = array_values(array_filter((array) ($this->shopify($context, $config, 'GET', '/webhooks.json')['webhooks'] ?? []), is_array(...)));

        return ['webhooks' => $webhooks, 'count' => count($webhooks)];
    }
}
