<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\ReferralActivation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A referral programme: when it runs, how long rewards are held, and the limits that keep it honest; the newest live one is offered.
 *
 * @property string $name
 * @property bool $is_active
 * @property bool $is_default
 * @property ?CarbonImmutable $starts_at
 * @property ?CarbonImmutable $ends_at
 * @property int $claim_hours
 * @property int $hold_days
 * @property bool $manual_approval
 * @property ?int $monthly_credit_cap
 * @property ?int $monthly_referral_limit
 * @property int $min_account_age_days
 * @property bool $block_same_domain
 * @property int $network_daily_limit how many sign-ups from one network count within the network window
 * @property bool $block_disposable_email whether sign-ups with throwaway addresses are refused
 * @property bool $block_shared_workspace whether people who already share a workspace are refused
 * @property bool $block_shared_card whether a referral paid with the referrer's own card is refused
 * @property int $network_window_hours how far back sign-ups from the same network are counted
 * @property ?int $velocity_alert_per_hour how many sign-ups on one link in an hour alert the operators; never when null
 * @property bool $allow_custom_codes whether members may choose their link's words
 * @property ReferralActivation $activation_work the work that counts towards activation
 * @property int $activation_min_count how many pieces of that work activate a referral
 * @property ?int $activation_window_days how long after joining the work must happen; any time when null
 * @property ?int $attribution_window_days how long after visiting a link a sign-up still counts; any time when null
 * @property ?list<string> $referrer_plan_ids the plans a referrer must be on to earn; any plan when empty
 * @property ?int $max_stacked_plan_days the most reward plan time a referrer can have ahead of them; no cap when null
 * @property bool $revoke_on_partial_refund whether a partly refunded payment also takes back what it earned
 * @property bool $require_verified_email whether the person who joined must confirm their email before the referral counts
 */
#[Fillable(['name', 'description', 'is_active', 'is_default', 'starts_at', 'ends_at', 'claim_hours', 'hold_days', 'manual_approval', 'monthly_credit_cap', 'monthly_referral_limit', 'min_account_age_days', 'block_same_domain', 'network_daily_limit', 'allow_custom_codes', 'activation_work', 'activation_min_count', 'activation_window_days', 'block_disposable_email', 'block_shared_workspace', 'block_shared_card', 'network_window_hours', 'velocity_alert_per_hour', 'attribution_window_days', 'referrer_plan_ids', 'max_stacked_plan_days', 'revoke_on_partial_refund', 'require_verified_email'])]
class ReferralProgram extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['is_active' => false, 'is_default' => false, 'claim_hours' => 24, 'hold_days' => 14, 'manual_approval' => false, 'min_account_age_days' => 0, 'block_same_domain' => true, 'network_daily_limit' => 5, 'allow_custom_codes' => true, 'activation_work' => 'any', 'activation_min_count' => 1, 'activation_window_days' => null, 'block_disposable_email' => true, 'block_shared_workspace' => true, 'block_shared_card' => true, 'network_window_hours' => 24, 'velocity_alert_per_hour' => null, 'attribution_window_days' => 30, 'max_stacked_plan_days' => null, 'revoke_on_partial_refund' => false, 'require_verified_email' => true];

    /** Keep one default at most: making one the default stops the others being it. */
    protected static function booted(): void
    {
        static::saved(function (self $program): void {
            if ($program->is_default && ($program->wasChanged('is_default') || $program->wasRecentlyCreated)) {
                self::query()->whereKeyNot($program->id)->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }

    /** Get the programme running now, if any: the default one while it runs, otherwise the newest running one. */
    public static function live(): ?self
    {
        return self::query()->where('is_active', true)
            ->where(fn (Builder $query): Builder => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $query): Builder => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderByDesc('is_default')->latest()->first();
    }

    /** Determine whether it is running now. */
    public function isLive(): bool
    {
        return $this->is_active && ($this->starts_at === null || $this->starts_at->lte(now())) && ($this->ends_at === null || $this->ends_at->gt(now()));
    }

    /**
     * Get what it rewards.
     *
     * @return HasMany<ReferralRule, $this>
     */
    public function rules(): HasMany
    {
        return $this->hasMany(ReferralRule::class, 'program_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_default' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'claim_hours' => 'integer', 'hold_days' => 'integer', 'manual_approval' => 'boolean', 'monthly_credit_cap' => 'integer', 'monthly_referral_limit' => 'integer', 'min_account_age_days' => 'integer', 'block_same_domain' => 'boolean', 'network_daily_limit' => 'integer', 'allow_custom_codes' => 'boolean', 'activation_work' => ReferralActivation::class, 'activation_min_count' => 'integer', 'activation_window_days' => 'integer', 'block_disposable_email' => 'boolean', 'block_shared_workspace' => 'boolean', 'block_shared_card' => 'boolean', 'network_window_hours' => 'integer', 'velocity_alert_per_hour' => 'integer', 'attribution_window_days' => 'integer', 'referrer_plan_ids' => 'array', 'max_stacked_plan_days' => 'integer', 'revoke_on_partial_refund' => 'boolean', 'require_verified_email' => 'boolean'];
    }
}
