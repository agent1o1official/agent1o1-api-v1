<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\BillingInterval;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Workspaces\Workspace;

/** A request to start a subscription through a gateway. */
final readonly class SubscriptionCheckout
{
    public function __construct(
        public Workspace $workspace,
        public Plan $plan,
        public BillingInterval $interval,
        public ?User $buyer,
        public int $trialDays,
        public string $successUrl,
        public string $cancelUrl,
    ) {}
}
