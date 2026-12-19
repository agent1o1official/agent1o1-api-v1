<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\PaymentGateway;
use Carbon\CarbonImmutable;

/** A gateway's word that charging a subscription's invoice failed, how many times so far, and when it tries again. */
final readonly class PaymentAttemptFailed
{
    public function __construct(
        public PaymentGateway $gateway,
        public ?string $subscriptionId,
        public ?string $customerId,
        public ?string $invoiceId,
        public int $attempts,
        public ?CarbonImmutable $nextAttemptAt,
    ) {}
}
