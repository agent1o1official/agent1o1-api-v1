<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\ReferralStatus;
use App\Models\Auth\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone who joined with a member's link, and how far they have come; each person is referred once.
 *
 * @property string $program_id
 * @property string $referrer_id
 * @property string $referred_id
 * @property ReferralStatus $status
 * @property ?string $rejection_reason
 * @property ?CarbonImmutable $verified_at
 * @property ?CarbonImmutable $activated_at
 * @property ?CarbonImmutable $converted_at
 * @property ?CarbonImmutable $refunded_at
 * @property int $payment_count how many subscription payments they made, the one that converted them included
 * @property ?string $last_payment_key the payment counted last, so a repeated event isn't counted twice
 * @property-read ReferralProgram $program
 * @property-read User $referrer
 * @property-read User $referred
 */
#[Fillable(['program_id', 'referrer_id', 'referred_id', 'status', 'rejection_reason', 'network_hash', 'source', 'verified_at', 'activated_at', 'converted_at', 'rejected_at'])]
class Referral extends Model
{
    use HasUuids;

    /**
     * Get the programme they joined under.
     *
     * @return BelongsTo<ReferralProgram, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(ReferralProgram::class, 'program_id');
    }

    /**
     * Get whose link it was.
     *
     * @return BelongsTo<User, $this>
     */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    /**
     * Get who joined.
     *
     * @return BelongsTo<User, $this>
     */
    public function referred(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_id');
    }

    /**
     * Get what it earned.
     *
     * @return HasMany<ReferralReward, $this>
     */
    public function rewards(): HasMany
    {
        return $this->hasMany(ReferralReward::class);
    }

    /** Count another of their payments, once per key, and get which one in line it is. */
    public function countPayment(string $key): int
    {
        self::query()->whereKey($this->id)
            ->where(fn (Builder $query): Builder => $query->whereNull('last_payment_key')->orWhere('last_payment_key', '!=', $key))
            ->increment('payment_count', 1, ['last_payment_key' => $key]);

        return $this->refresh()->payment_count;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => ReferralStatus::class, 'payment_count' => 'integer', 'source' => 'array', 'verified_at' => 'datetime', 'activated_at' => 'datetime', 'converted_at' => 'datetime', 'refunded_at' => 'datetime', 'rejected_at' => 'datetime'];
    }
}
