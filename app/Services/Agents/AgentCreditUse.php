<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Contracts\Workflows\ReportsCreditUse;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Report the agents whose conversations spent the most credits. */
final readonly class AgentCreditUse implements ReportsCreditUse
{
    /** Get the key its list is shown under. */
    public function key(): string
    {
        return 'top_agents';
    }

    /**
     * Get the agents that spent the most since a moment.
     *
     * @return list<array{id: string, name: string, credits: int, count: int}>
     */
    public function top(string $workspaceId, CarbonInterface $since, int $limit): array
    {
        return array_values(DB::table('runtime_turns')->join('runtime_sessions', 'runtime_sessions.id', '=', 'runtime_turns.session_id')->join('agent_threads', 'agent_threads.id', '=', 'runtime_sessions.host_id')->join('agents', 'agents.id', '=', 'agent_threads.agent_id')
            ->where('runtime_sessions.workspace_id', $workspaceId)->where('runtime_sessions.host', AgentHost::KEY)->where('runtime_turns.created_at', '>=', $since)
            ->selectRaw('agents.id as id, agents.name as name, sum(runtime_turns.credits) as credits, count(*) as turns')
            ->groupBy('agents.id', 'agents.name')->orderByDesc('credits')->limit($limit)->get()
            ->map(fn (object $row): array => ['id' => Cast::string($row->id ?? ''), 'name' => Cast::string($row->name ?? ''), 'credits' => Cast::int($row->credits ?? 0), 'count' => Cast::int($row->turns ?? 0)])->all());
    }
}
