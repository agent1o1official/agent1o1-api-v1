<?php

declare(strict_types=1);

namespace App\Models\Workflows;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step on a workflow's draft canvas, kept by its key so saves touch only what changed.
 *
 * Pinned data stands in for the step's output while building and testing.
 *
 * @property ?array<string, mixed> $config
 * @property ?array<string, mixed> $position
 * @property ?array<string, mixed> $pinned_data
 * @property ?CarbonImmutable $pinned_at
 */
#[Fillable(['workflow_id', 'key', 'type', 'config', 'position'])]
class WorkflowNode extends Model
{
    use HasUuids;

    /**
     * Get the workflow.
     *
     * @return BelongsTo<Workflow, $this>
     */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'config' => 'array',
            'position' => 'array',
            'pinned_data' => 'array',
            'pinned_at' => 'datetime',
        ];
    }
}
