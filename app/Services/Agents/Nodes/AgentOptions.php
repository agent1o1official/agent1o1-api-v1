<?php

declare(strict_types=1);

namespace App\Services\Agents\Nodes;

use App\Contracts\Integrations\OptionsSource;
use App\Models\Agents\Agent;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;
use Illuminate\Database\Eloquent\Builder;

/** List the workspace's agents for an Agent or Route to Agent step. */
final class AgentOptions implements OptionsSource
{
    /**
     * Get the sources it loads.
     *
     * @return list<string>
     */
    public function sources(): array
    {
        return ['workspace.agents'];
    }

    /** Load one page of choices. */
    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $agents = Agent::query()->where('workspace_id', $query->workspace->id)
            ->when($query->search, fn (Builder $agents, string $search): Builder => $agents->whereLike('name', '%'.addcslashes($search, '\\%_').'%'))
            ->orderBy('name')->limit(200)->get(['id', 'name', 'description']);

        return new NodeOptionsPage($agents->map(fn (Agent $agent): NodeOption => new NodeOption($agent->id, $agent->name, $agent->description)));
    }
}
