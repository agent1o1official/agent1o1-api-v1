<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A gateway price or plan id a plan sold at before its price changed; subscribers still on it are mapped back to the plan through here.
 *
 * @property PaymentGateway $gateway
 * @property BillingInterval $interval
 * @property ?CarbonImmutable $retired_at
 * @property-read ?Plan $plan
 */
#[Table('plan_price_history')]
#[Fillable(['plan_id', 'gateway', 'interval', 'price_id', 'amount_cents', 'retired_at'])]
class PlanPriceHistory extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    /**
     * Get the plan.
     *
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['gateway' => PaymentGateway::class, 'interval' => BillingInterval::class, 'amount_cents' => 'integer', 'retired_at' => 'datetime'];
    }
}
