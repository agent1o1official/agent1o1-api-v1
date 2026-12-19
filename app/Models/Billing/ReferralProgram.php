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
 * @property int $network_daily_limit
 * @property bool $allow_custom_codes whether members may choose their link's words
 * @property ReferralActivation $activation_work the work that counts towards activation
 * @property int $activation_min_count how many pieces of that work activate a referral
 * @property ?int $activation_window_days how long after joining the work must happen; any time when null
 */
#[Fillable(['name', 'description', 'is_active', 'is_default', 'starts_at', 'ends_at', 'claim_hours', 'hold_days', 'manual_approval', 'monthly_credit_cap', 'monthly_referral_limit', 'min_account_age_days', 'block_same_domain', 'network_daily_limit', 'allow_custom_codes', 'activation_work', 'activation_min_count', 'activation_window_days'])]
class ReferralProgram extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['is_active' => false, 'is_default' => false, 'claim_hours' => 24, 'hold_days' => 14, 'manual_approval' => false, 'min_account_age_days' => 0, 'block_same_domain' => true, 'network_daily_limit' => 5, 'allow_custom_codes' => true, 'activation_work' => 'any', 'activation_min_count' => 1, 'activation_window_days' => null];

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
        return ['is_active' => 'boolean', 'is_default' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'claim_hours' => 'integer', 'hold_days' => 'integer', 'manual_approval' => 'boolean', 'monthly_credit_cap' => 'integer', 'monthly_referral_limit' => 'integer', 'min_account_age_days' => 'integer', 'block_same_domain' => 'boolean', 'network_daily_limit' => 'integer', 'allow_custom_codes' => 'boolean', 'activation_work' => ReferralActivation::class, 'activation_min_count' => 'integer', 'activation_window_days' => 'integer'];
    }
}
