<?php

declare(strict_types=1);

namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Which variant of an experiment one workspace sees, fixed once assigned.
 *
 * @property string $variant
 */
#[Fillable(['experiment_id', 'workspace_id', 'variant', 'assigned_at'])]
#[WithoutTimestamps]
class ExperimentAssignment extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['assigned_at' => 'datetime'];
    }
}
