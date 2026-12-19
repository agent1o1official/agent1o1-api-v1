<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Enums\Agents\ReflectionRunStatus;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * One review of an agent's recent conversations, and how it went.
 *
 * @property ReflectionRunStatus $status
 * @property int $conversations_count
 * @property int $reflections_count
 * @property ?string $skip_reason
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 * @property-read Workspace $workspace
 * @property-read Agent $agent
 */
#[Fillable(['workspace_id', 'agent_id', 'status', 'conversations_count', 'reflections_count', 'skip_reason', 'error', 'triggered_by', 'started_at', 'finished_at'])]
class AgentReflectionRun extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'running', 'conversations_count' => 0, 'reflections_count' => 0];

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
     * Get the agent.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class)->withTrashed();
    }

    /**
     * Get what it proposed.
     *
     * @return HasMany<AgentReflection, $this>
     */
    public function reflections(): HasMany
    {
        return $this->hasMany(AgentReflection::class, 'run_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReflectionRunStatus::class,
            'conversations_count' => 'integer',
            'reflections_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
