<?php

declare(strict_types=1);

namespace App\Models\Billing;

use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * One charge against a workspace's credits, made once per thing charged for (its source).
 *
 * overage_credits is the part billed later as overage; debt_credits is what nothing could pay for.
 */
#[Fillable(['workspace_id', 'usage_period_id', 'source_type', 'source_id', 'credits', 'overage_credits', 'debt_credits', 'reason'])]
class CreditTransaction extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'overage_credits' => 0,
        'debt_credits' => 0,
        'reason' => null,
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
     * Get what each grant paid towards the charge.
     *
     * @return HasMany<CreditGrantAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(CreditGrantAllocation::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credits' => 'integer',
            'overage_credits' => 'integer',
            'debt_credits' => 'integer',
        ];
    }
}
