<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\PlanGrantSource;
use App\Enums\Billing\PlanGrantStatus;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A plan a workspace holds without a subscription: bought for life, or given.
 *
 * @property PlanGrantSource $source
 * @property PlanGrantStatus $status
 * @property ?PaymentGateway $gateway
 * @property ?string $checkout_reference
 * @property ?CarbonImmutable $granted_at
 * @property ?CarbonImmutable $expires_at
 * @property ?CarbonImmutable $end_reminded_at
 * @property-read Workspace $workspace
 * @property-read ?Plan $plan
 */
#[Fillable([
    'workspace_id', 'plan_id', 'purchased_by', 'source', 'status', 'price_cents', 'currency', 'gateway',
    'checkout_reference', 'payment_reference', 'granted_at', 'expires_at',
])]
class PlanGrant extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'status' => 'pending',
        'checkout_reference' => null,
        'payment_reference' => null,
        'granted_at' => null,
        'expires_at' => null,
    ];

    /**
     * Get the workspace that holds it.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get the plan granted.
     *
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * Keep only grants that entitle the workspace now.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', PlanGrantStatus::Active)
            ->where(fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => PlanGrantSource::class,
            'status' => PlanGrantStatus::class,
            'gateway' => PaymentGateway::class,
            'price_cents' => 'integer',
            'granted_at' => 'datetime',
            'expires_at' => 'datetime',
            'end_reminded_at' => 'datetime',
        ];
    }
}
