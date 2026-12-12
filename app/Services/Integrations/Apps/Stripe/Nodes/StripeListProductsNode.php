<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_list_products', category: 'stripe')]
class StripeListProductsNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: List Products';
    }

    public function description(): string
    {
        return 'Lists products, newest first.';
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
                'active' => Field::select('Status', ['' => 'Any', 'true' => 'Active', 'false' => 'Archived']),
                'limit' => Field::integer('Max results', null, 25, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->listOutput($context, $config, '/products', 'products', [
            'active' => filled($config['active'] ?? null) ? filter_var($config['active'], FILTER_VALIDATE_BOOLEAN) : null,
        ]);
    }
}
