<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\PaymentGateway;
use Carbon\CarbonImmutable;

/** An invoice as a gateway reports it, amounts in cents. */
final readonly class InvoiceData
{
    public function __construct(
        public PaymentGateway $gateway,
        public string $id,
        public ?string $number,
        public string $status,
        public string $currency,
        public ?string $description,
        public int $total,
        public int $subtotal,
        public int $tax,
        public int $amountDue,
        public CarbonImmutable $date,
        public ?CarbonImmutable $dueDate,
        public ?string $hostedUrl,
        public ?string $pdfUrl,
    ) {}
}
