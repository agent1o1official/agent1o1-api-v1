<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_finalize_invoice', category: 'stripe')]
class StripeFinalizeInvoiceNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Finalize Invoice';
    }

    public function description(): string
    {
        return 'Locks a draft invoice so it can be paid. An invoice set to charge automatically is charged soon after.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['invoice_id'],
            'properties' => [
                ...$this->credentialFields(),
                'invoice_id' => Field::text('Invoice ID', null, 'in_...'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->stripe($context, $config, 'POST', '/invoices/'.$this->stripeId($config, 'invoice_id', 'in', 'invoice id').'/finalize');
    }
}
