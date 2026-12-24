<?php

declare(strict_types=1);

namespace App\Events\Billing;

use App\Models\Billing\Subscription;
use Illuminate\Foundation\Events\Dispatchable;

/** A paid subscription started another period. */
final readonly class SubscriptionPaidAgain
{
    use Dispatchable;

    public function __construct(public Subscription $subscription) {}
}
