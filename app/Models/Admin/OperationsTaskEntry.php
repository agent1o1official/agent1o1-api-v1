<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One completion or snooze of an operations task, for one period.
 *
 * @property ?CarbonImmutable $snoozed_until
 * @property-read ?SuperAdmin $admin
 */
#[Fillable(['operations_task_id', 'type', 'period', 'note', 'snoozed_until', 'super_admin_id'])]
class OperationsTaskEntry extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    /**
     * Get the task it is for.
     *
     * @return BelongsTo<OperationsTask, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(OperationsTask::class, 'operations_task_id');
    }

    /**
     * Get the admin who did it.
     *
     * @return BelongsTo<SuperAdmin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(SuperAdmin::class, 'super_admin_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['snoozed_until' => 'datetime'];
    }
}
