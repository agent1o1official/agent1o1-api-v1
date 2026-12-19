<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Shopify\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'shopify_search_customers', category: 'shopify')]
class ShopifySearchCustomersNode extends AbstractShopifyNode
{
    public function name(): string
    {
        return 'Shopify: Search Customers';
    }

    public function description(): string
    {
        return 'Finds customers by name, email, phone, tag or city, such as email:ada@example.com or tag:vip.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['query'],
            'properties' => [
                ...$this->credentialFields(),
                'query' => Field::text('Query', 'Words to find, or field:value such as email:ada@example.com, tag:vip, country:Canada.', 'email:ada@example.com'),
                'limit' => Field::integer('Max results', null, 25, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->listOutput($context, $config, '/customers/search.json', 'customers', ['query' => $this->requiredString($config, 'query', 'The query')]);
    }
}
