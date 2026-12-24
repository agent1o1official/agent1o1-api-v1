<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_list_disputes', category: 'stripe')]
class StripeListDisputesNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: List Disputes';
    }

    public function description(): string
    {
        return 'Lists disputes (chargebacks), newest first.';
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
                'charge_id' => Field::advanced(Field::text('Charge ID', null, 'ch_...')),
                'payment_intent_id' => Field::advanced(Field::text('Payment intent ID', null, 'pi_...')),
                'since' => Field::advanced(Field::datetime('Created after', 'Only records created at or after this time.')),
                'until' => Field::advanced(Field::datetime('Created before', 'Only records created at or before this time.')),
                'limit' => Field::integer('Max results', null, 25, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->listOutput($context, $config, '/disputes', 'disputes', [
            'charge' => $this->optionalId($config, 'charge_id', 'ch', 'charge id'),
            'payment_intent' => $this->optionalId($config, 'payment_intent_id', 'pi', 'payment intent id'),
            'created' => $this->createdRange($config),
        ]);
    }
}
