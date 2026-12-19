<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_delete_customer', category: 'shopify')]
class ShopifyDeleteCustomerNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Delete Customer';
    }

    public function description(): string
    {
        return 'Deletes a customer. Shopify refuses if they have orders. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['customer_id'],
            'properties' => [
                ...$this->credentialFields(),
                'customer_id' => Field::dynamic('Customer', 'shopify.customers', null, '207119551'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->shopifyId($config, 'customer_id', 'customer id');
        $this->shopify($context, $config, 'DELETE', "/customers/{$id}.json");

        return ['deleted' => true, 'customer_id' => $id];
    }
}
