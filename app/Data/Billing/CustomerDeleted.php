<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\PaymentGateway;

/** A gateway's word that a workspace's customer record was deleted there, taking its subscriptions with it. */
final readonly class CustomerDeleted
{
    public function __construct(
        public PaymentGateway $gateway,
        public string $customerId,
    ) {}
}
