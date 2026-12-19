<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Enums\Admin\BackupStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One database backup run and where its file went.
 *
 * @property BackupStatus $status
 * @property string $disk
 * @property ?string $path
 * @property ?CarbonImmutable $finished_at
 */
#[Fillable(['status', 'disk', 'path', 'size_bytes', 'triggered_by', 'error', 'started_at', 'finished_at'])]
class Backup extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => BackupStatus::class, 'size_bytes' => 'integer', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
