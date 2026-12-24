<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Enums\Ai\PlatformKeyUsage;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Routing\SeatContextRepository;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * How a workspace's AI calls use keys: when the platform's keys may be used, and whether members may add personal keys.
 *
 * A workspace without one has the defaults.
 *
 * @property PlatformKeyUsage $platform_usage
 */
#[Fillable(['workspace_id', 'platform_usage', 'allow_personal_keys', 'team_keys_cover_personal_assistants'])]
class WorkspaceAiKeyPolicy extends Model
{
    use HasUuids;

    /** Forget the workspace's cached routing whenever it changes. */
    #[Override]
    protected static function booted(): void
    {
        static::saved(function (self $policy): void {
            SeatContextRepository::bump($policy->workspace_id);
        });
        static::deleted(function (self $policy): void {
            SeatContextRepository::bump($policy->workspace_id);
        });
    }

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'platform_usage' => 'when_no_key',
        'allow_personal_keys' => true,
        'team_keys_cover_personal_assistants' => false,
    ];

    /** Get a workspace's policy, or the defaults when it has none saved. */
    public static function forWorkspace(string $workspaceId): self
    {
        return self::query()->where('workspace_id', $workspaceId)->first() ?? new self(['workspace_id' => $workspaceId]);
    }

    /**
     * Get the workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'platform_usage' => PlatformKeyUsage::class,
            'allow_personal_keys' => 'boolean',
            'team_keys_cover_personal_assistants' => 'boolean',
        ];
    }
}
