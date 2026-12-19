<?php

declare(strict_types=1);

namespace App\Models\Admin;

use App\Enums\Admin\TaskCadence;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A recurring job of running the platform that a person does, such as testing a backup restore each month.
 *
 * @property TaskCadence $cadence
 * @property bool $enabled
 */
#[Fillable(['key', 'title', 'description', 'cadence', 'sort_order', 'enabled', 'created_by', 'check', 'target'])]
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

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['cadence' => TaskCadence::class, 'enabled' => 'boolean', 'sort_order' => 'integer'];
    }
}
