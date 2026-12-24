<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Stripe\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'stripe_get_invoice', category: 'stripe')]
class StripeGetInvoiceNode extends AbstractStripeNode
{
    public function name(): string
    {
        return 'Stripe: Get Invoice';
    }

    public function description(): string
    {
        return 'Reads one invoice.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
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
        return $this->stripe($context, $config, 'GET', '/invoices/'.$this->stripeId($config, 'invoice_id', 'in', 'invoice id'));
    }
}
