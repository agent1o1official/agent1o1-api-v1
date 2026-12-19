<?php

declare(strict_types=1);

namespace App\Models\Billing;

use Carbon\CarbonImmutable;
use Database\Factories\Billing\ReferralVisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One opening of a referral link: where the visitor came from, the campaign, and a hashed address, so a signup can be traced back to it; kept for a limited time.
 *
 * @property string $referral_code_id
 * @property ?string $visitor_id the visitor's random id from the browser, not tied to an account until they sign up
 * @property ?string $landing_url
 * @property ?string $referrer_url
 * @property ?string $utm_source
 * @property ?string $utm_medium
 * @property ?string $utm_campaign
 * @property ?string $ip_hash
 * @property ?string $claimed_by the account that signed up from it
 * @property CarbonImmutable $created_at
 */
#[Fillable(['referral_code_id', 'visitor_id', 'landing_url', 'referrer_url', 'utm_source', 'utm_medium', 'utm_campaign', 'ip_hash', 'claimed_by'])]
class ReferralVisit extends Model
{
    /** @use HasFactory<ReferralVisitFactory> */
    use HasFactory, HasUuids, MassPrunable;

    /**
     * Get the code that was followed.
     *
     * @return BelongsTo<ReferralCode, $this>
     */
    public function referralCode(): BelongsTo
    {
        return $this->belongsTo(ReferralCode::class);
    }

    /**
     * Get the visits old enough to delete.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(config()->integer('billing.referral_visits_keep_days')));
    }

    /**
     * Get the visit's campaign and pages, as a referral keeps them.
     *
     * @return array<string, string>
     */
    public function source(): array
    {
        return array_filter($this->only(['utm_source', 'utm_medium', 'utm_campaign', 'landing_url', 'referrer_url']), fn (mixed $value): bool => is_string($value) && $value !== '');
    }
}
