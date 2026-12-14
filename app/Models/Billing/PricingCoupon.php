<?php

declare(strict_types=1);

namespace App\Models\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A discount code customers type at checkout, mirrored into Stripe as a coupon and a promotion code.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property ?int $percent_off
 * @property ?int $amount_off
 * @property ?string $currency
 * @property string $duration
 * @property ?int $duration_in_months
 * @property ?int $max_redemptions
 * @property ?CarbonImmutable $expires_at
 * @property ?list<string> $plan_ids
 * @property ?string $stripe_coupon_id
 * @property ?string $stripe_promotion_code_id
 * @property bool $is_active
 * @property int $times_redeemed
 */
#[Fillable(['code', 'name', 'percent_off', 'amount_off', 'currency', 'duration', 'duration_in_months', 'max_redemptions', 'expires_at', 'plan_ids', 'stripe_coupon_id', 'stripe_promotion_code_id', 'is_active', 'times_redeemed', 'created_by'])]
class PricingCoupon extends Model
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
            'percent_off' => 'integer',
            'amount_off' => 'integer',
            'duration_in_months' => 'integer',
            'max_redemptions' => 'integer',
            'expires_at' => 'datetime',
            'plan_ids' => 'array',
            'is_active' => 'boolean',
            'times_redeemed' => 'integer',
        ];
    }
}
