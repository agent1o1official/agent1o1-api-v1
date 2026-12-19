<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_delete_webhook', category: 'shopify')]
class ShopifyDeleteWebhookNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Delete Webhook';
    }

    public function description(): string
    {
        return 'Removes a webhook.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['webhook_id'],
            'properties' => [
                ...$this->credentialFields(),
                'webhook_id' => Field::text('Webhook ID', null, '4759306'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->shopifyId($config, 'webhook_id', 'webhook id');
        $this->shopify($context, $config, 'DELETE', "/webhooks/{$id}.json");

        return ['deleted' => true, 'webhook_id' => $id];
    }
}
