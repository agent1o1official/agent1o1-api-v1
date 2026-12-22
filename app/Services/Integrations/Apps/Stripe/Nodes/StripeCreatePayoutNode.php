<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'stripe_create_payout', category: 'stripe')]
class StripeCreatePayoutNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Create Payout';
    }

    public function description(): string
    {
        return 'Pays out part of the available balance to the bank account.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['amount', 'currency'],
            'properties' => [
                ...$this->credentialFields(),
                'amount' => Field::integer('Amount', 'In the smallest unit of the currency.', null, 1),
                'currency' => Field::text('Currency', null, 'usd'),
                'method' => Field::select('Speed', ['standard' => 'Standard', 'instant' => 'Instant (fee)'], null, 'standard'),
                'description' => Field::advanced(Field::text('Description')),
                'metadata' => Field::advanced(Field::keyValue('Metadata', 'Your own notes on the record, such as an order id.')),
                'idempotency_key' => $this->idempotencyField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $method = Cast::string($config['method'] ?? 'standard');

        if (! in_array($method, ['standard', 'instant'], true)) {
            throw new InvalidArgumentException('The speed is standard or instant.');
        }

        return $this->stripe($context, $config, 'POST', '/payouts', [
            'amount' => $this->amount($config, 'amount', 'The amount'),
            'currency' => $this->currency($config),
            'method' => $method,
            ...$this->filled($config, ['description']),
            'metadata' => $this->metadata($config),
        ], $this->idempotencyKey($context, $config));
    }
}
