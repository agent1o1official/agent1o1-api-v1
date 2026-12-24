<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_get_dispute', category: 'stripe')]
class StripeGetDisputeNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Get Dispute';
    }

    public function description(): string
    {
        return 'Reads one dispute, with its reason, status and the date the evidence is due.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['dispute_id'],
            'properties' => [
                ...$this->credentialFields(),
                'dispute_id' => Field::text('Dispute ID', null, 'dp_...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->stripe($context, $config, 'GET', '/disputes/'.$this->stripeId($config, 'dispute_id', 'dp', 'dispute id'));
    }
}
