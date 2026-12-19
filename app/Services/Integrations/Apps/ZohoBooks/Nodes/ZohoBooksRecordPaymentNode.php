<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

#[AsNode(type: 'zoho_books_record_payment', category: 'zoho_books')]
class ZohoBooksRecordPaymentNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: Record Payment';
    }

    public function description(): string
    {
        return 'Records a payment from a customer, optionally against an invoice.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['customer_id', 'amount'],
            'properties' => [
                ...$this->credentialFields(),
                'customer_id' => $this->customerField(),
                'amount' => Field::text('Amount', null, '120.00'),
                'invoice_id' => Field::advanced(Field::text('Apply to invoice', 'An invoice id. Empty keeps the payment unapplied.')),
                'mode' => Field::advanced(Field::select('Payment mode', ['cash' => 'Cash', 'check' => 'Check', 'creditcard' => 'Credit card', 'banktransfer' => 'Bank transfer', 'bankremittance' => 'Bank remittance', 'autotransaction' => 'Auto transaction', 'others' => 'Others'], null, 'banktransfer')),
                'date' => Field::advanced(Field::datetime('Payment date', 'Empty is today.')),
                'reference' => Field::advanced(Field::text('Reference')),
                'description' => Field::advanced(Field::textarea('Notes')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $amount = Cast::string($config['amount'] ?? '');

        if (! is_numeric($amount) || Cast::float($amount) <= 0) {
            throw new InvalidArgumentException('The amount must be a number above zero.');
        }

        $invoiceId = $this->optionalId($config, 'invoice_id', 'The invoice');
        $payment = $this->books($context, $config, 'POST', '/customerpayments', [], array_filter([
            'customer_id' => $this->numericId($config, 'customer_id', 'The customer'),
            'payment_mode' => in_array($config['mode'] ?? null, ['cash', 'check', 'creditcard', 'banktransfer', 'bankremittance', 'autotransaction', 'others'], true) ? $config['mode'] : 'banktransfer',
            'amount' => Cast::float($amount),
            'date' => $this->date($config, 'date') ?? Date::now()->format('Y-m-d'),
            'reference_number' => filled($config['reference'] ?? null) ? trim(Cast::string($config['reference'])) : null,
            'description' => filled($config['description'] ?? null) ? Cast::string($config['description']) : null,
            'invoices' => $invoiceId === null ? null : [['invoice_id' => $invoiceId, 'amount_applied' => Cast::float($amount)]],
        ], fn (mixed $value): bool => $value !== null));

        return $this->shapePayment(Cast::array($payment['payment'] ?? []));
    }
}
