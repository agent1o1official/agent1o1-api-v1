<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Enums\Agents\ScoreGrade;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How one conversation with an agent went, as last scored; scoring it again replaces this.
 *
 * @property ScoreGrade $grade
 * @property ?list<array{key: string, result: string, reason: string}> $criteria
 * @property ?list<string> $tags
 * @property ?array<string, ?string> $data
 * @property CarbonImmutable $scored_at
 * @property-read Workspace $workspace
 * @property-read Agent $agent
 * @property-read AgentConversation $conversation
 */
#[Fillable(['workspace_id', 'agent_id', 'conversation_id', 'grade', 'outcome', 'sentiment', 'summary', 'criteria', 'tags', 'data', 'scored_at'])]
class AgentScore extends Model
{
    use HasUuids;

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
     * Get the conversation.
     *
     * @return BelongsTo<AgentConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AgentConversation::class, 'conversation_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['grade' => ScoreGrade::class, 'criteria' => 'array', 'tags' => 'array', 'data' => 'array', 'scored_at' => 'datetime'];
    }
}
