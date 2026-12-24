<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

/**
 * A saved set of test cases for an agent, run by hand or each time a version is published.
 *
 * @property bool $run_on_publish
 * @property-read Workspace $workspace
 * @property-read Agent $agent
 */
#[Fillable(['workspace_id', 'agent_id', 'name', 'description', 'run_on_publish', 'created_by'])]
class AgentEvalSuite extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['run_on_publish' => true];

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
     * Get its cases in order.
     *
     * @return HasMany<AgentEvalCase, $this>
     */
    public function cases(): HasMany
    {
        return $this->hasMany(AgentEvalCase::class, 'suite_id')->orderBy('position');
    }

    /**
     * Get its runs.
     *
     * @return HasMany<AgentEvalRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(AgentEvalRun::class, 'suite_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['run_on_publish' => 'boolean'];
    }
}
