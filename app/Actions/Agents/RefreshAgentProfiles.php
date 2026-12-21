<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Jobs\Channels\RefreshAccountProfileJob;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentDeployment;
use App\Models\Channels\ChannelAccount;
use App\Services\Agents\AgentChannelDestination;

/**
 * Present every account an agent is the default on as the agent's current name and description.
 */
final readonly class RefreshAgentProfiles
{
    /**
     * Queue a refresh for each of those accounts.
     */
    public function handle(Agent $agent): void
    {
        $deployments = AgentDeployment::query()->where('agent_id', $agent->id)->pluck('id');
        $accounts = ChannelAccount::query()->where('destination', AgentChannelDestination::KEY)->whereIn('destination_id', $deployments)->get();

        foreach ($accounts as $account) {
            dispatch(new RefreshAccountProfileJob($account->id));
        }
    }
}
