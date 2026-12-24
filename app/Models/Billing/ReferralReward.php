<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\ReferralRewardStatus;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralTrigger;
use App\Models\Auth\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One reward earned or given by hand, with its values fixed when it was earned, so changing a rule never changes it.
 *
 * @property ?string $referral_id
 * @property ?string $rule_id
 * @property string $user_id
 * @property ?string $workspace_id
 * @property ReferralTrigger $trigger
 * @property ReferralRewardType $reward
 * @property ?int $credits
 * @property ?string $plan_id
 * @property ?int $days
 * @property ?int $amount_cents
 * @property ?string $balance_transaction_id
 * @property ReferralRewardStatus $status
 * @property ?CarbonImmutable $grant_after
 * @property ?CarbonImmutable $granted_at
 * @property ?string $credit_grant_id
 * @property ?string $plan_grant_id
 * @property-read ?Referral $referral
 * @property-read User $user
 * @property-read ?Plan $plan
 */
#[Fillable(['referral_id', 'rule_id', 'user_id', 'workspace_id', 'trigger', 'reward', 'credits', 'plan_id', 'days', 'amount_cents', 'status', 'grant_after', 'granted_at', 'revoked_at', 'reason', 'credit_grant_id', 'plan_grant_id', 'balance_transaction_id', 'idempotency_key'])]
class ReferralReward extends Model
{
    use HasUuids;

    /**
     * Get the referral that earned it.
     *
     * @return BelongsTo<Referral, $this>
     */
    public function referral(): BelongsTo
    {
        return $this->belongsTo(Referral::class);
    }

    /**
     * Get who it is for.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the plan it gives time on.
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
        return ['trigger' => ReferralTrigger::class, 'reward' => ReferralRewardType::class, 'credits' => 'integer', 'days' => 'integer', 'amount_cents' => 'integer', 'status' => ReferralRewardStatus::class, 'grant_after' => 'datetime', 'granted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
