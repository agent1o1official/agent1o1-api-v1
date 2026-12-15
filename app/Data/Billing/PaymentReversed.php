<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\PaymentGateway;

/** A gateway's word that a payment was refunded or disputed, so what it bought is taken back. */
final readonly class PaymentReversed
{
    public function __construct(
        public PaymentGateway $gateway,
        public string $paymentReference,
        public string $reason,
        public ?string $customerId = null,
    ) {}
}
