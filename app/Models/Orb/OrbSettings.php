<?php

declare(strict_types=1);

namespace App\Models\Orb;

use App\Enums\Ai\ModelEffort;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A member's Orb settings in a workspace: whether all their scheduled tasks are paused, which messaging service each kind of message goes to, whether Orb may search their past chats, and whether they agreed to Orb learning their writing style.
 *
 * @property ?CarbonImmutable $schedules_paused_at
 * @property ?array<string, string> $delivery_routes
 * @property bool $chat_search_enabled
 * @property ?bool $style_learning
 * @property ?string $model_catalog_id the model the member chose, else the workspace's default
 * @property ?ModelEffort $effort
 * @property ?array{source: string, strict?: bool} $model_source where the chosen model runs: automatically, a platform route or the workspace's own key
 * @property ?string $custom_instructions what the member wants Orb to follow in every chat
 * @property ?CarbonImmutable $proactive_started_at when their brief and check-ins were first set up
 */
#[Fillable(['workspace_id', 'user_id', 'schedules_paused_at', 'delivery_routes', 'chat_search_enabled', 'style_learning', 'model_catalog_id', 'effort', 'proactive_started_at', 'custom_instructions', 'model_source'])]
#[Table(name: 'orb_settings')]
class OrbSettings extends Model
{
    use HasUuids;

    /** Get a member's settings, as saved or the defaults. */
    public static function for(string $workspaceId, string $userId): self
    {
        return self::query()->firstOrNew(['workspace_id' => $workspaceId, 'user_id' => $userId], ['chat_search_enabled' => true]);
    }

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
            'chat_search_enabled' => 'boolean',
            'style_learning' => 'boolean',
            'effort' => ModelEffort::class,
            'model_source' => 'array',
            'proactive_started_at' => 'datetime',
        ];
    }
}
