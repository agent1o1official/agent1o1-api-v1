<?php

declare(strict_types=1);

namespace App\Models\Agents;

use App\Enums\Agents\AgentToolKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One tool on an agent's draft: an app step with fixed settings, a Playbook, a knowledge collection, a skill, or a sub-agent, named by ref.
 *
 * @property AgentToolKind $kind
 * @property ?array<string, mixed> $config
 * @property ?list<string> $exposed_fields
 * @property ?array<string, mixed> $rule when it runs, asks or never runs, whatever the agent's mode
 * @property-read Agent $agent
 */
#[Fillable(['agent_id', 'kind', 'ref', 'config', 'exposed_fields', 'rule'])]
class AgentTool extends Model
{
    use HasUuids;

    /**
     * Get the agent.
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Get it as a version snapshot keeps it.
     *
     * @return array{kind: string, ref: string, config: ?array<string, mixed>, exposed_fields: ?list<string>, rule: ?array<string, mixed>}
     */
    public function toSnapshot(): array
    {
        return ['kind' => $this->kind->value, 'ref' => $this->ref, 'config' => $this->config, 'exposed_fields' => $this->exposed_fields, 'rule' => $this->rule];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AgentToolKind::class,
            'config' => 'array',
            'exposed_fields' => 'array',
            'rule' => 'array',
        ];
    }
}
