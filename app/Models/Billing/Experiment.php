<?php

declare(strict_types=1);

namespace App\Models\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An A/B test on something the business can change without code, such as trial credits: weighted variants, each with its own settings.
 *
 * @property string $id
 * @property string $key
 * @property string $name
 * @property list<array{key: string, weight: int, settings?: array<string, mixed>}> $variants
 * @property ?float $guard_threshold
 * @property string $status
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $created_at
 */
#[Fillable(['key', 'name', 'hypothesis', 'variants', 'guard_threshold', 'status', 'stopped_reason', 'started_at', 'stopped_at', 'created_by'])]
class Experiment extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['variants' => 'array', 'guard_threshold' => 'float', 'started_at' => 'datetime', 'stopped_at' => 'datetime'];
    }
}
