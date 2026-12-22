<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One month (or billing cycle) of a workspace's credit use, with the allowance it started with.
 *
 * A null credits_limit means unlimited.
 *
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property ?list<int> $notified_thresholds
 * @property int $carried_allowance_used allowance already used in the paid cycle this period replaced early
 * @property-read Workspace $workspace
 */
#[Fillable(['workspace_id', 'plan_id', 'subscription_id', 'starts_at', 'ends_at', 'credits_used', 'credits_limit', 'carried_allowance_used', 'overage_credits_used', 'overage_credits_billed', 'notified_thresholds', 'out_of_credits_notified_at'])]
class UsagePeriod extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'credits_used' => 0,
        'carried_allowance_used' => 0,
        'overage_credits_used' => 0,
        'overage_credits_billed' => 0,
        'notified_thresholds' => null,
        'out_of_credits_notified_at' => null,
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
     * Get the plan the period's allowance came from.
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
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'credits_used' => 'integer',
            'credits_limit' => 'integer',
            'carried_allowance_used' => 'integer',
            'overage_credits_used' => 'integer',
            'overage_credits_billed' => 'integer',
            'notified_thresholds' => 'array',
            'out_of_credits_notified_at' => 'datetime',
        ];
    }
}
