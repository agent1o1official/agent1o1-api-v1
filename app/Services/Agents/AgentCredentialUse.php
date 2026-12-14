<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Contracts\Integrations\ReportsCredentialUse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentTool;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Integrations\Nodes\Cast;

/** Report the agents with tools that pin a connected account. */
final readonly class AgentCredentialUse implements ReportsCredentialUse
{
    /** Get the key its list is shown under. */
    public function key(): string
    {
        return 'agents';
    }

    /**
     * List the agents and how many of their tools pin the account.
     *
     * @return list<array{id: string, name: string, count: int}>
     */
    public function uses(ConnectorCredential $credential): array
    {
        $counts = AgentTool::query()->whereIn('agent_id', Agent::query()->where('workspace_id', $credential->workspace_id)->select('id'))
            ->where('config->credential_id', $credential->id)->selectRaw('agent_id, count(*) as tools')->groupBy('agent_id')->pluck('tools', 'agent_id');

        return array_values(Agent::query()->whereKey($counts->keys())->orderBy('name')->get(['id', 'name'])
            ->map(fn (Agent $agent): array => ['id' => $agent->id, 'name' => $agent->name, 'count' => Cast::int($counts->get($agent->id, 0))])->all());
    }
}
