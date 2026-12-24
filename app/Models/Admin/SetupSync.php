<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Enums\Admin\SetupSyncStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What the last sync of one setup dataset applied, so the next can tell whether its code changed.
 *
 * @property string $dataset
 * @property string $checksum
 * @property SetupSyncStatus $status
 * @property ?CarbonImmutable $synced_at
 */
#[Fillable(['dataset', 'checksum', 'version', 'status', 'rows_before', 'rows_after', 'error', 'synced_at'])]
class SetupSync extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => SetupSyncStatus::class, 'version' => 'integer', 'rows_before' => 'integer', 'rows_after' => 'integer', 'synced_at' => 'datetime'];
    }
}
