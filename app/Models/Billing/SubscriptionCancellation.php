<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\CancellationOffer;
use App\Enums\Billing\CancellationOutcome;
use App\Enums\Billing\CancellationReason;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A record of someone cancelling, or being kept by an offer, and why.
 *
 * @property ?BillingInterval $interval
 * @property ?CancellationReason $reason
 * @property ?CancellationOffer $offer
 * @property CancellationOutcome $outcome
 */
#[Fillable([
    'workspace_id', 'user_id', 'plan_id', 'interval', 'reason', 'comment', 'offer', 'outcome',
    'discount_percent', 'discount_months', 'months_subscribed',
])]
class SubscriptionCancellation extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interval' => BillingInterval::class,
            'reason' => CancellationReason::class,
            'offer' => CancellationOffer::class,
            'outcome' => CancellationOutcome::class,
        ];
    }
}
