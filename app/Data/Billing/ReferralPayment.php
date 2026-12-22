<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\BillingInterval;

/** A payment by someone who joined with a link, as far as reward rules look at it; a subscription's amount is its plan's list price. */
final readonly class ReferralPayment
{
    /**
     * @param  string  $source  subscription, credit_pack or lifetime
     * @param  int  $number  which of their subscription payments it is, counting from one
     */
    public function __construct(
        public string $source,
        public int $cents,
        public ?BillingInterval $interval = null,
        public int $number = 1,
    ) {}
}
