<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The health checks' answer at one moment, kept to show how health changed.
 *
 * @property array<string, mixed> $checks
 */
#[Fillable(['status', 'checks'])]
class SystemHealthSnapshot extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['checks' => 'array'];
    }
}
