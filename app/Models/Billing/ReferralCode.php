<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\ReferralStatus;
use App\Models\Auth\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * A member's own link code, and the workspace their rewards go to.
 *
 * @property string $user_id
 * @property string $code
 * @property bool $is_active
 * @property ?string $reward_workspace_id
 * @property int $visits
 * @property ?string $program_id the programme its sign-ups join while that programme runs, instead of the live one
 * @property ?int $max_uses how many people may join through it, rejected ones not counted
 * @property ?CarbonImmutable $expires_at
 * @property string $rule_multiplier how much the referrer's rewards are scaled by, for partner deals
 * @property ?CarbonImmutable $custom_code_set_at when the member chose their own words; they may do it once
 * @property-read User $user
 * @property-read ?ReferralProgram $program
 */
#[Fillable(['user_id', 'code', 'is_active', 'reward_workspace_id', 'visits', 'program_id', 'max_uses', 'expires_at', 'rule_multiplier', 'custom_code_set_at'])]
class ReferralCode extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = ['is_active' => true, 'visits' => 0, 'rule_multiplier' => '1.00'];

    /**
     * Get whose it is.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the programme it was set to.
     *
     * @return BelongsTo<ReferralProgram, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(ReferralProgram::class, 'program_id');
    }

    /** Get how much the referrer's rewards are scaled by. */
    public function multiplier(): float
    {
        return max(0.0, (float) $this->rule_multiplier);
    }

    /** Determine whether new sign-ups may still join through it: switched on, not expired and under its limit. */
    public function isUsable(): bool
    {
        if (! $this->is_active || $this->expires_at?->isPast() === true) {
            return false;
        }

        return $this->max_uses === null || Referral::query()->where('referrer_id', $this->user_id)->where('status', '!=', ReferralStatus::Rejected)->count() < $this->max_uses;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'visits' => 'integer', 'max_uses' => 'integer', 'expires_at' => 'datetime', 'rule_multiplier' => 'decimal:2', 'custom_code_set_at' => 'datetime'];
    }
}
