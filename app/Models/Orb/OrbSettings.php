<?php

declare(strict_types=1);

namespace App\Models\Orb;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A member's Orb settings in a workspace: whether all their scheduled tasks are paused, and which messaging service each kind of message goes to.
 *
 * @property ?CarbonImmutable $schedules_paused_at
 * @property ?array<string, string> $delivery_routes
 */
#[Fillable(['workspace_id', 'user_id', 'schedules_paused_at', 'delivery_routes'])]
#[Table(name: 'orb_settings')]
class OrbSettings extends Model
{
    use HasUuids;

    /** Determine whether the member has paused all their scheduled tasks. */
    public static function schedulesPaused(string $workspaceId, string $userId): bool
    {
        return self::query()->where('workspace_id', $workspaceId)->where('user_id', $userId)->whereNotNull('schedules_paused_at')->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'schedules_paused_at' => 'datetime',
            'delivery_routes' => 'array',
        ];
    }
}
