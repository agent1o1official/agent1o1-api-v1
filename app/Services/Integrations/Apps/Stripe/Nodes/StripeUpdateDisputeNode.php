<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_update_dispute', category: 'stripe')]
class StripeUpdateDisputeNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Update Dispute';
    }

    public function description(): string
    {
        return 'Adds evidence to a dispute, and sends it to the bank when you say so. Once sent it can\'t be changed.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['dispute_id'],
            'properties' => [
                ...$this->credentialFields(),
                'dispute_id' => Field::text('Dispute ID', null, 'dp_...'),
                'evidence' => Field::json('Evidence', 'Stripe\'s evidence fields as JSON, such as {"customer_name": "Ada", "product_description": "Pro plan", "uncategorized_text": "..."}.'),
                'submit' => Field::boolean('Send to the bank now', 'Submits the evidence. It can\'t be changed afterwards.'),
                'metadata' => Field::advanced(Field::keyValue('Metadata', 'Your own notes on the record, such as an order id.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $evidence = $this->decoded($config['evidence'] ?? null, 'The evidence') ?? [];
        $evidence = collect($evidence)->reject(fn (mixed $value): bool => is_array($value) || $value === null)->map(fn (mixed $value): string => Cast::string($value))->all();

        return $this->stripe($context, $config, 'POST', '/disputes/'.$this->stripeId($config, 'dispute_id', 'dp', 'dispute id'), [
            'evidence' => $evidence !== [] ? $evidence : null,
            'submit' => filter_var($config['submit'] ?? false, FILTER_VALIDATE_BOOLEAN) ?: null,
            'metadata' => $this->metadata($config),
        ]);
    }
}
