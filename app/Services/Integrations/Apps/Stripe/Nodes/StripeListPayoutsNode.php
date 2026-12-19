<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_list_payouts', category: 'stripe')]
class StripeListPayoutsNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: List Payouts';
    }

    public function description(): string
    {
        return 'Lists payouts to the bank account, newest first.';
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
                'status' => Field::select('Status', ['' => 'Any', 'pending' => 'Pending', 'in_transit' => 'In transit', 'paid' => 'Paid', 'failed' => 'Failed', 'canceled' => 'Cancelled']),
                'since' => Field::advanced(Field::datetime('Created after', 'Only records created at or after this time.')),
                'until' => Field::advanced(Field::datetime('Created before', 'Only records created at or before this time.')),
                'limit' => Field::integer('Max results', null, 25, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->listOutput($context, $config, '/payouts', 'payouts', [
            'status' => filled($config['status'] ?? null) ? Cast::string($config['status']) : null,
            'created' => $this->createdRange($config),
        ]);
    }
}
