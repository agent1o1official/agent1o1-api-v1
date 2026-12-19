<?php

declare(strict_types=1);

namespace App\Models\Ai;

use App\Data\Ai\TokenUsage;
use App\Enums\Ai\AiCallKind;
use App\Enums\Ai\AiCallStatus;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

/**
 * One call to an AI provider, or one step of an agent's call: what it used, what it cost us, and how it ended.
 *
 * Calls older than config('ai.calls.retention_days') are pruned.
 *
 * @property CarbonImmutable $occurred_at
 * @property AiCallKind $kind
 * @property AiCallStatus $status
 * @property float $provider_cost_usd
 */
#[Fillable([
    'occurred_at', 'workspace_id', 'user_id', 'feature', 'agent_class', 'kind', 'call_id', 'invocation_id', 'step', 'run_id',
    'subject_type', 'subject_id', 'trace_id', 'provider', 'model', 'own_key', 'ai_provider_credential_id', 'status',
    'error_class', 'error_message', 'latency_ms', 'input_tokens', 'cache_read_tokens', 'cache_write_tokens', 'output_tokens',
    'reasoning_tokens', 'tool_calls', 'units', 'provider_cost_usd', 'price_status', 'price_version_id',
])]
class AiCallEvent extends Model
{
    use HasUuids;
    use MassPrunable;

    public const null UPDATED_AT = null;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'own_key' => false,
        'input_tokens' => 0,
        'cache_read_tokens' => 0,
        'cache_write_tokens' => 0,
        'output_tokens' => 0,
        'reasoning_tokens' => 0,
        'tool_calls' => 0,
        'provider_cost_usd' => 0,
    ];

    /**
     * Get the workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** Get the tokens it used. */
    public function tokenUsage(): TokenUsage
    {
        return new TokenUsage($this->input_tokens, $this->output_tokens, $this->cache_read_tokens, $this->cache_write_tokens, $this->reasoning_tokens);
    }

    /**
     * Get the calls past the retention window.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('occurred_at', '<', now()->subDays(max(7, config()->integer('ai.calls.retention_days', 180))));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'kind' => AiCallKind::class,
            'status' => AiCallStatus::class,
            'step' => 'integer',
            'own_key' => 'boolean',
            'latency_ms' => 'integer',
            'input_tokens' => 'integer',
            'cache_read_tokens' => 'integer',
            'cache_write_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'tool_calls' => 'integer',
            'units' => 'integer',
            'provider_cost_usd' => 'float',
        ];
    }
}
