<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Enums\Admin\TaskCadence;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A recurring job of running the platform that a person does, such as testing a backup restore each month.
 *
 * @property TaskCadence $cadence
 * @property bool $enabled
 * @property ?string $assigned_to the super admin it is for; null for anyone
 * @property ?int $due_after_hours how long into each period it should be done by; null for any time in it
 */
#[Fillable(['key', 'title', 'description', 'cadence', 'sort_order', 'enabled', 'created_by', 'check', 'target', 'assigned_to', 'due_after_hours'])]
class OperationsTask extends Model
{
    use HasUuids;

    /**
     * Get its completions and snoozes.
     *
     * @return HasMany<OperationsTaskEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(OperationsTaskEntry::class);
    }

    /** Get when it should be done this period; a task added partway through gets its full time from when it was added. */
    public function dueAt(CarbonInterface $now): ?CarbonImmutable
    {
        if ($this->due_after_hours === null) {
            return null;
        }

        $added = CarbonImmutable::instance($this->created_at ?? $now);

        return $this->cadence->periodStart($now, $added)->addHours($this->due_after_hours)->max($added->addHours($this->due_after_hours));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['cadence' => TaskCadence::class, 'enabled' => 'boolean', 'sort_order' => 'integer', 'due_after_hours' => 'integer'];
    }
}
