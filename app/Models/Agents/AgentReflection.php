<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Enums\Agents\ReflectionStatus;
use App\Enums\Agents\ReflectionType;
use App\Models\Skills\Skill;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * An improvement a review proposed, with the conversations that support it; nothing changes until someone applies it.
 *
 * @property ReflectionType $type
 * @property ?list<string> $evidence
 * @property int $confidence
 * @property int $support_count
 * @property ReflectionStatus $status
 * @property ?CarbonImmutable $decided_at
 * @property-read Agent $agent
 * @property-read AgentReflectionRun $run
 * @property-read ?Skill $targetSkill
 */
#[Fillable(['workspace_id', 'agent_id', 'run_id', 'type', 'title', 'rationale', 'proposed_text', 'target_skill_id', 'evidence', 'confidence', 'support_count', 'status', 'decided_by', 'decided_at'])]
class AgentReflection extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'pending'];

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
     * Get the review that proposed it.
     *
     * @return BelongsTo<AgentReflectionRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AgentReflectionRun::class, 'run_id');
    }

    /**
     * Get the skill a fix is for.
     *
     * @return BelongsTo<Skill, $this>
     */
    public function targetSkill(): BelongsTo
    {
        return $this->belongsTo(Skill::class, 'target_skill_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ReflectionType::class,
            'status' => ReflectionStatus::class,
            'evidence' => 'array',
            'confidence' => 'integer',
            'support_count' => 'integer',
            'decided_at' => 'datetime',
        ];
    }
}
