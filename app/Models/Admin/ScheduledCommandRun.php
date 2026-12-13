<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One run of a scheduled command, so super admins see what ran, when, and whether it failed.
 *
 * @property CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 */
#[Fillable(['command', 'started_at', 'finished_at', 'exit_code', 'duration_ms', 'error'])]
#[WithoutTimestamps]
class ScheduledCommandRun extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'exit_code' => 'integer', 'duration_ms' => 'integer'];
    }
}
