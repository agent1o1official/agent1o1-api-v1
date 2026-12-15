<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Enums\Agents\AgentAutonomy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * A workspace's limits on all its agents: the freest they may act, rules no agent setting gets past, and how long an approval waits.
 *
 * @property ?AgentAutonomy $max_autonomy
 * @property bool $allow_destructive_on_autopilot
 * @property ?list<array<string, mixed>> $guardrails
 * @property ?int $approval_expires_minutes
 */
#[Fillable(['workspace_id', 'max_autonomy', 'allow_destructive_on_autopilot', 'guardrails', 'approval_expires_minutes'])]
class AgentPolicy extends Model
{
    use HasUuids;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'max_autonomy' => null,
        'allow_destructive_on_autopilot' => false,
        'guardrails' => null,
        'approval_expires_minutes' => null,
    ];

    /** Get a workspace's policy, or an unsaved one with no limits. */
    public static function for(string $workspaceId): self
    {
        return self::query()->where('workspace_id', $workspaceId)->first() ?? new self(['workspace_id' => $workspaceId]);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_autonomy' => AgentAutonomy::class,
            'allow_destructive_on_autopilot' => 'boolean',
            'guardrails' => 'array',
            'approval_expires_minutes' => 'integer',
        ];
    }
}
