<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_list_customers', category: 'stripe')]
class StripeListCustomersNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: List Customers';
    }

    public function description(): string
    {
        return 'Lists customers, newest first, optionally only the ones with an email address.';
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
                'email' => Field::text('Email', 'Only customers with exactly this email address.', 'ada@example.com'),
                'since' => Field::advanced(Field::datetime('Created after', 'Only records created at or after this time.')),
                'until' => Field::advanced(Field::datetime('Created before', 'Only records created at or before this time.')),
                'limit' => Field::integer('Max results', null, 25, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->listOutput($context, $config, '/customers', 'customers', [
            'email' => filled($config['email'] ?? null) ? trim(Cast::string($config['email'])) : null,
            'created' => $this->createdRange($config),
        ]);
    }
}
