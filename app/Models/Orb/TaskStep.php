<?php

declare(strict_types=1);

namespace App\Models\Orb;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step of a task, ticked off by the member or Orb.
 *
 * @property int $position
 * @property ?CarbonImmutable $done_at
 * @property-read Task $task
 */
#[Fillable(['task_id', 'position', 'title', 'done_at'])]
#[Table(name: 'orb_task_steps')]
class TaskStep extends Model
{
    use HasUuids;

    /**
     * Get the task.
     *
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'done_at' => 'datetime',
        ];
    }
}
