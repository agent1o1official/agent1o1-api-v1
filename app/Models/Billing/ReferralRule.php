<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Data\Billing\ReferralPayment;
use App\Enums\Billing\ReferralOnPlan;
use App\Enums\Billing\ReferralRecipient;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralTrigger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One reward a programme gives: what earns it, who gets it and what it is.
 *
 * @property string $program_id
 * @property string $name
 * @property ReferralTrigger $trigger
 * @property ReferralRecipient $recipient
 * @property ReferralRewardType $reward
 * @property ?int $credits
 * @property ?string $plan_id
 * @property ?int $days
 * @property ?int $amount_cents
 * @property ?int $milestone
 * @property ?int $max_per_person
 * @property ?int $amount_percent
 * @property ?int $hold_days
 * @property ReferralOnPlan $if_already_on_plan
 * @property ?int $fallback_credits
 * @property ?array{plan_slugs?: list<string>, payment_sources?: list<string>, billing_intervals?: list<string>, min_payment_cents?: int, nth_payment_min?: int, nth_payment_max?: int} $conditions
 * @property ?CarbonImmutable $starts_at
 * @property ?CarbonImmutable $ends_at
 * @property-read ReferralProgram $program
 * @property-read ?Plan $plan
 */
#[Fillable(['program_id', 'name', 'is_active', 'trigger', 'recipient', 'reward', 'credits', 'plan_id', 'days', 'amount_cents', 'milestone', 'max_per_person', 'sort_order', 'amount_percent', 'hold_days', 'if_already_on_plan', 'fallback_credits', 'conditions', 'starts_at', 'ends_at'])]
class ReferralRule extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['if_already_on_plan' => 'credits'];

    /** Determine whether the rule is running at a time, between its start and end dates. */
    public function runsAt(CarbonInterface $at): bool
    {
        return ($this->starts_at === null || $this->starts_at->lte($at)) && ($this->ends_at === null || $this->ends_at->gt($at));
    }

    /** Determine whether the person who joined meets the rule's conditions, given their plan's slug. */
    public function allowsPlan(?string $planSlug): bool
    {
        $slugs = $this->conditions['plan_slugs'] ?? [];

        return $slugs === [] || ($planSlug !== null && in_array($planSlug, $slugs, true));
    }

    /** Determine whether a payment meets the rule's conditions: how it was made, how much it was, how often it comes and which one in line it is. */
    public function allowsPayment(ReferralPayment $payment): bool
    {
        $sources = $this->conditions['payment_sources'] ?? [];
        $intervals = $this->conditions['billing_intervals'] ?? [];

        return ($sources === [] || in_array($payment->source, $sources, true))
            && ($intervals === [] || in_array($payment->interval?->value, $intervals, true))
            && $payment->cents >= ($this->conditions['min_payment_cents'] ?? 0)
            && $payment->number >= ($this->conditions['nth_payment_min'] ?? 1)
            && $payment->number <= ($this->conditions['nth_payment_max'] ?? PHP_INT_MAX);
    }

    /**
     * Get its programme.
     *
     * @return BelongsTo<ReferralProgram, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(ReferralProgram::class, 'program_id');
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
        return ['is_active' => 'boolean', 'trigger' => ReferralTrigger::class, 'recipient' => ReferralRecipient::class, 'reward' => ReferralRewardType::class, 'credits' => 'integer', 'days' => 'integer', 'amount_cents' => 'integer', 'milestone' => 'integer', 'max_per_person' => 'integer', 'sort_order' => 'integer', 'amount_percent' => 'integer', 'hold_days' => 'integer', 'if_already_on_plan' => ReferralOnPlan::class, 'fallback_credits' => 'integer', 'conditions' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
