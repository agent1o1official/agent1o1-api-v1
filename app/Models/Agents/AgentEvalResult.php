<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Enums\Agents\EvalResultStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * How one case did in a run: the agent's answer, the tools it reached for, and each expectation graded.
 *
 * @property EvalResultStatus $status
 * @property ?list<string> $tool_calls
 * @property ?list<array{type: string, value: string, passed: bool, reason: ?string}> $assertions
 * @property ?list<array{type: string, value: string}> $case_assertions
 * @property-read AgentEvalRun $run
 * @property-read AgentEvalCase $case
 * @property-read ?AgentConversation $conversation
 */
#[Fillable(['eval_run_id', 'case_id', 'conversation_id', 'status', 'output', 'tool_calls', 'assertions', 'error', 'case_name', 'case_input', 'case_assertions'])]
class AgentEvalResult extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'running'];

    /**
     * Get the run.
     *
     * @return BelongsTo<AgentEvalRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AgentEvalRun::class, 'eval_run_id');
    }

    /**
     * Get the case.
     *
     * @return BelongsTo<AgentEvalCase, $this>
     */
    public function case(): BelongsTo
    {
        return $this->belongsTo(AgentEvalCase::class, 'case_id')->withTrashed();
    }

    /**
     * Get the conversation the case was answered in.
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
        return [
            'status' => EvalResultStatus::class,
            'tool_calls' => 'array',
            'assertions' => 'array',
            'case_assertions' => 'array',
        ];
    }
}
