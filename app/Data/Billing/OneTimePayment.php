<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\OneTimePurchase;
use App\Enums\Billing\PaymentGateway;

/** A gateway's word that a one-time purchase was paid. */
final readonly class OneTimePayment
{
    public function __construct(
        public PaymentGateway $gateway,
        public OneTimePurchase $purchase,
        public string $purchaseId,
        public ?string $paymentReference,
        public ?string $checkoutReference,
        public ?string $customerId = null,
    ) {}
}
