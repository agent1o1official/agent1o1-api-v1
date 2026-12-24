<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Database\Factories\Billing\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A workspace's recurring payment for a plan, mirrored from its gateway.
 *
 * @property PaymentGateway $gateway
 * @property ?string $credits_plan_id the plan whose credits still apply until an upgrade has been charged
 * @property SubscriptionStatus $status
 * @property ?BillingInterval $interval
 * @property ?CarbonImmutable $trial_ends_at
 * @property ?CarbonImmutable $ends_at
 * @property ?CarbonImmutable $current_period_starts_at
 * @property ?CarbonImmutable $current_period_ends_at
 * @property ?CarbonImmutable $trial_reminded_at
 * @property ?CarbonImmutable $end_reminded_at
 * @property ?CarbonImmutable $dunning_started_at when charging it first failed, while the gateway still retries
 * @property int $dunning_attempts
 * @property ?string $dunning_invoice_id
 * @property ?CarbonImmutable $dunning_next_attempt_at
 * @property-read ?Plan $plan
 * @property-read Workspace $workspace
 */
#[Fillable([
    'workspace_id', 'plan_id', 'credits_plan_id', 'gateway', 'gateway_id', 'gateway_customer_id', 'gateway_price', 'status', 'interval',
    'trial_ends_at', 'ends_at', 'current_period_starts_at', 'current_period_ends_at',
])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory, HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'trial_ends_at' => null,
        'ends_at' => null,
        'credits_plan_id' => null,
        'dunning_started_at' => null,
        'dunning_attempts' => 0,
        'dunning_invoice_id' => null,
        'dunning_next_attempt_at' => null,
    ];

    /**
     * Forget the ending reminder whenever the end moves, whoever moves it, so a new end is reminded about too.
     */
    #[Override]
    protected static function booted(): void
    {
        static::updating(function (self $subscription): void {
            if ($subscription->isDirty('ends_at')) {
                $subscription->end_reminded_at = null;
            }
        });
    }

    /**
     * Get the workspace that pays.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get the plan paid for.
     *
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** Determine whether the subscription entitles the workspace to its plan. */
    public function isEntitling(): bool
    {
        return in_array($this->status, SubscriptionStatus::entitling(), true);
    }

    /** Determine whether it is still in its free trial. */
    public function onTrial(): bool
    {
        return $this->status === SubscriptionStatus::Trialing && ($this->trial_ends_at?->isFuture() ?? false);
    }

    /** Determine whether it still exists at the gateway and may bill again. */
    public function isLive(): bool
    {
        return in_array($this->status, SubscriptionStatus::live(), true);
    }

    /** Determine whether it is canceled but paid up until its end date. */
    public function onGracePeriod(): bool
    {
        return $this->ends_at?->isFuture() ?? false;
    }

    /**
     * Keep only subscriptions that entitle their workspace to the plan.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function entitling(Builder $query): void
    {
        $query->whereIn('status', SubscriptionStatus::entitlingValues());
    }

    /**
     * Keep only subscriptions that have been paid for or started a trial, and may bill again.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function billable(Builder $query): void
    {
        $query->whereIn('status', array_values(array_diff(SubscriptionStatus::liveValues(), [SubscriptionStatus::Incomplete->value])));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gateway' => PaymentGateway::class,
            'status' => SubscriptionStatus::class,
            'interval' => BillingInterval::class,
            'trial_ends_at' => 'datetime',
            'ends_at' => 'datetime',
            'current_period_starts_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'trial_reminded_at' => 'datetime',
            'dunning_started_at' => 'datetime',
            'dunning_attempts' => 'integer',
            'dunning_next_attempt_at' => 'datetime',
            'end_reminded_at' => 'datetime',
        ];
    }
}
