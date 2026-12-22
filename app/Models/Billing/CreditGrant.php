<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\CreditGrantSource;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A batch of credits a workspace received, and how many are left.
 *
 * @property CreditGrantSource $source
 * @property int $debt_settled credits of the workspace's debt this grant paid off when it was given
 * @property CarbonImmutable $starts_at
 * @property ?CarbonImmutable $expires_at
 * @property ?CarbonImmutable $expired_at
 * @property ?CarbonImmutable $revoked_at
 * @property ?int $lapsed the credits still unspent when it ran out or its period closed
 */
#[Fillable([
    'workspace_id', 'usage_period_id', 'source', 'amount', 'remaining', 'debt_settled', 'priority', 'starts_at', 'expires_at',
    'expired_at', 'revoked_at', 'lapsed', 'revoke_reason', 'reference_type', 'reference_id', 'payment_reference',
    'idempotency_key', 'granted_by', 'reason',
])]
class CreditGrant extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'expires_at' => null,
        'expired_at' => null,
        'revoked_at' => null,
        'reason' => null,
        'debt_settled' => 0,
    ];

    /**
     * Get the workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get what each charge took from the grant.
     *
     * @return HasMany<CreditGrantAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(CreditGrantAllocation::class);
    }

    /** Determine whether the grant can be spent from right now. */
    public function isSpendable(): bool
    {
        return $this->revoked_at === null
            && $this->expired_at === null
            && $this->remaining > 0
            && $this->starts_at->lte(now())
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * Keep only grants that can be spent now, in the order they are spent: soonest to expire first.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function spendable(Builder $query): void
    {
        $query->whereNull('revoked_at')
            ->whereNull('expired_at')
            ->where('remaining', '>', 0)
            ->where('starts_at', '<=', now())
            ->where(fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByRaw('expires_at is null')
            ->oldest('expires_at')
            ->orderBy('priority')->oldest();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => CreditGrantSource::class,
            'amount' => 'integer',
            'remaining' => 'integer',
            'debt_settled' => 'integer',
            'priority' => 'integer',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'expired_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
