<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Enums\Billing\ReferralRecipient;
use App\Enums\Billing\ReferralRewardType;
use App\Enums\Billing\ReferralTrigger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
 * @property-read ReferralProgram $program
 * @property-read ?Plan $plan
 */
#[Fillable(['program_id', 'name', 'is_active', 'trigger', 'recipient', 'reward', 'credits', 'plan_id', 'days', 'amount_cents', 'milestone', 'max_per_person', 'sort_order'])]
class ReferralRule extends Model
{
    use HasUuids;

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
        return ['is_active' => 'boolean', 'trigger' => ReferralTrigger::class, 'recipient' => ReferralRecipient::class, 'reward' => ReferralRewardType::class, 'credits' => 'integer', 'days' => 'integer', 'amount_cents' => 'integer', 'milestone' => 'integer', 'max_per_person' => 'integer', 'sort_order' => 'integer'];
    }
}
