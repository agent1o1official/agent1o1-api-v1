<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_get_event', category: 'stripe')]
class StripeGetEventNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Get Event';
    }

    public function description(): string
    {
        return 'Reads one event (Stripe keeps them for 30 days), with the object it is about.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['event_id'],
            'properties' => [
                ...$this->credentialFields(),
                'event_id' => Field::text('Event ID', null, 'evt_...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeEvent($this->stripe($context, $config, 'GET', '/events/'.$this->stripeId($config, 'event_id', 'evt', 'event id')));
    }
}
