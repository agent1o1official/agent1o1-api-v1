<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Enums\Agents\EvalRunStatus;
use App\Enums\Agents\EvalRunTrigger;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * One run of a suite against an agent version, or its draft: each case answered in a fresh conversation and graded.
 *
 * @property EvalRunStatus $status
 * @property EvalRunTrigger $trigger
 * @property int $total
 * @property int $passed
 * @property int $failed
 * @property bool $regressed
 * @property ?CarbonImmutable $started_at
 * @property ?CarbonImmutable $finished_at
 * @property-read Workspace $workspace
 * @property-read AgentEvalSuite $suite
 * @property-read Agent $agent
 * @property-read ?AgentVersion $version
 */
#[Fillable(['workspace_id', 'suite_id', 'agent_id', 'agent_version_id', 'status', 'trigger', 'total', 'passed', 'failed', 'regressed', 'error', 'triggered_by', 'started_at', 'finished_at'])]
class AgentEvalRun extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['status' => 'running', 'trigger' => 'manual', 'total' => 0, 'passed' => 0, 'failed' => 0, 'regressed' => false];

    /** Get the share of cases that passed, from 0 to 1. */
    public function passRate(): float
    {
        return $this->total === 0 ? 0.0 : $this->passed / $this->total;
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
     * Get the suite.
     *
     * @return BelongsTo<AgentEvalSuite, $this>
     */
    public function suite(): BelongsTo
    {
        return $this->belongsTo(AgentEvalSuite::class, 'suite_id');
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
     * Get the version tested, or none for the draft.
     *
     * @return BelongsTo<AgentVersion, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(AgentVersion::class, 'agent_version_id');
    }

    /**
     * Get its results, one per case.
     *
     * @return HasMany<AgentEvalResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(AgentEvalResult::class, 'eval_run_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => EvalRunStatus::class,
            'trigger' => EvalRunTrigger::class,
            'total' => 'integer',
            'passed' => 'integer',
            'failed' => 'integer',
            'regressed' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
