<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Enums\Agents\PlanStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A plan a person approved for a conversation: the actions the agent may take without asking again, each once.
 *
 * @property PlanStatus $status
 * @property list<array{tool: string, summary: string, arguments: array<string, mixed>, done: bool, skipped?: bool}> $steps
 * @property-read AgentConversation $conversation
 */
#[Fillable(['conversation_id', 'goal', 'steps', 'status'])]
class AgentPlan extends Model
{
    use HasUuids;

    /**
     * Get the conversation it is for.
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
        return ['steps' => 'array', 'status' => PlanStatus::class];
    }
}
