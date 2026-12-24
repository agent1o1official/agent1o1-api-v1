<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_complete_draft_order', category: 'shopify')]
class ShopifyCompleteDraftOrderNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Complete Draft Order';
    }

    public function description(): string
    {
        return 'Turns a draft order into an order, paid or waiting for payment.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['draft_order_id'],
            'properties' => [
                ...$this->credentialFields(),
                'draft_order_id' => Field::text('Draft order ID', null, '994118539'),
                'payment_pending' => Field::boolean('Leave payment pending', 'On: the order waits for payment. Off: it is marked paid.', true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->shopifyId($config, 'draft_order_id', 'draft order id');

        return Cast::array($this->shopify($context, $config, 'PUT', "/draft_orders/{$id}/complete.json", [], ['payment_pending' => filter_var($config['payment_pending'] ?? true, FILTER_VALIDATE_BOOLEAN)])['draft_order']);
    }
}
