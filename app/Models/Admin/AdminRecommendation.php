<?php

declare(strict_types=1);

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Something the platform suggests a super admin look at or change, kept until acted on or dismissed.
 *
 * @property ?array<string, mixed> $data
 * @property string $status
 */
#[Fillable(['fingerprint', 'kind', 'title', 'detail', 'data', 'status', 'decided_by', 'decided_at', 'last_seen_at'])]
class AdminRecommendation extends Model
{
    use HasUuids;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'array', 'decided_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }
}
