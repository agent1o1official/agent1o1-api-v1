<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Exceptions\Agents\DeploymentRefused;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentDeployment;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Services\Agents\AgentChannelDestination;
use Illuminate\Support\Facades\DB;

/** Put a published agent on a channel account, so the account's customers reach it; the account answers to nothing else. */
final readonly class DeployAgent
{
    /**
     * Deploy it.
     *
     * @param  array{monthly_credit_limit?: ?int, idle_minutes?: int, fallback_message?: ?string}  $settings
     *
     * @throws DeploymentRefused
     */
    public function handle(Agent $agent, ChannelAccount $account, ?User $user, array $settings = []): AgentDeployment
    {
        if (! $agent->isPublished()) {
            throw new DeploymentRefused("Publish {$agent->name} before putting it on a channel.");
        }

        if ($account->workspace_id !== $agent->workspace_id) {
            throw new DeploymentRefused('That channel account isn\'t in this workspace.');
        }

        if (AgentDeployment::query()->where('channel_account_id', $account->id)->exists() || ($account->destination !== null && $account->destination !== AgentChannelDestination::KEY)) {
            throw new DeploymentRefused('That channel account already answers to something else. Remove it there first.');
        }

        return DB::transaction(function () use ($agent, $account, $user, $settings): AgentDeployment {
            $deployment = AgentDeployment::query()->create([...$settings, 'workspace_id' => $agent->workspace_id, 'agent_id' => $agent->id, 'channel_account_id' => $account->id, 'created_by' => $user?->id]);
            $account->update(['destination' => AgentChannelDestination::KEY, 'destination_id' => $deployment->id]);

            return $deployment;
        });
    }

    /** Take an agent off its channel account, which goes back to answering no one in particular. */
    public function remove(AgentDeployment $deployment): void
    {
        DB::transaction(function () use ($deployment): void {
            ChannelAccount::query()->whereKey($deployment->channel_account_id)->where('destination', AgentChannelDestination::KEY)->update(['destination' => null, 'destination_id' => null]);
            $deployment->delete();
        });
    }
}
