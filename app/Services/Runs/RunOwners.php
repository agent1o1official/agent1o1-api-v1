<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Models\Runs\Run;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;

/**
 * Name what each run belongs to, its workflow or its agent, even after that was deleted, so history still says what ran.
 *
 * Read straight from the tables, since runs sit below workflows and agents.
 */
final readonly class RunOwners
{
    /**
     * Give each run the names of its workflow and agent, for its resource.
     *
     * @param  iterable<Run>  $runs
     */
    public function name(iterable $runs): void
    {
        $owners = $this->of($runs);

        foreach ($runs as $run) {
            $run->setAttribute('owner', $owners[$run->id] ?? null);
        }
    }

    /**
     * Get the name of each run's workflow and the agent it ran for, keyed by run id.
     *
     * @param  iterable<Run>  $runs
     *
     * @return array<string, array{workflow_name: ?string, agent: ?array{id: string, name: string, icon: ?string, color: ?string}}>
     */
    public function of(iterable $runs): array
    {
        $workflowIds = [];
        $agentIds = [];

        foreach ($runs as $run) {
            if (is_string($run->workflow_id)) {
                $workflowIds[] = $run->workflow_id;
            }

            if (is_string($agentId = $this->agentId($run))) {
                $agentIds[] = $agentId;
            }
        }

        $workflows = $workflowIds === [] ? [] : DB::table('workflows')->whereIn('id', array_unique($workflowIds))->pluck('name', 'id')->all();
        $agents = $agentIds === [] ? [] : DB::table('agents')->whereIn('id', array_unique($agentIds))->get(['id', 'name', 'icon', 'color'])->keyBy('id')->all();
        $owners = [];

        foreach ($runs as $run) {
            $agent = $agents[$this->agentId($run) ?? ''] ?? null;
            $workflowName = $workflows[$run->workflow_id ?? ''] ?? null;
            $owners[$run->id] = [
                'workflow_name' => is_string($workflowName) ? $workflowName : null,
                'agent' => is_object($agent) && is_string($agent->id ?? null) && is_string($agent->name ?? null) ? ['id' => $agent->id, 'name' => $agent->name, 'icon' => is_string($agent->icon ?? null) ? $agent->icon : null, 'color' => is_string($agent->color ?? null) ? $agent->color : null] : null,
            ];
        }

        return $owners;
    }

    /**
     * Find a workspace's workflows and agents by name, deleted ones included.
     *
     * @return array{workflow_ids: list<string>, agent_ids: list<string>}
     */
    public function named(string $workspaceId, string $search): array
    {
        return ['workflow_ids' => $this->idsNamed('workflows', $workspaceId, $search), 'agent_ids' => $this->idsNamed('agents', $workspaceId, $search)];
    }

    /**
     * Get the ids of a table's rows whose name contains the search.
     *
     * @return list<string>
     */
    private function idsNamed(string $table, string $workspaceId, string $search): array
    {
        return array_values(DB::table($table)->where('workspace_id', $workspaceId)->whereLike('name', '%'.addcslashes($search, '\\%_').'%')->pluck('id')->map(Cast::string(...))->all());
    }

    /** Get the agent a run worked for, when it did. */
    private function agentId(Run $run): ?string
    {
        $agentId = is_array($run->agent_context) ? ($run->agent_context['agent_id'] ?? null) : null;

        return is_string($agentId) ? $agentId : null;
    }
}
