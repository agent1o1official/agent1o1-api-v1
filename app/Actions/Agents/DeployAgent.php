<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Enums\Channels\ChannelKind;
use App\Exceptions\Agents\DeploymentRefused;
use App\Jobs\Channels\RefreshAccountProfileJob;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentDeployment;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;
use App\Services\Agents\AgentChannelDestination;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Put a published agent on a channel account, so the account's customers reach it; the account answers to nothing else.
 *
 * On Slack, Teams and Discord, more agents can join an account that has a
 * default one, each answering in the channels it is given.
 */
final readonly class DeployAgent
{
    /**
     * Deploy it.
     *
     * @param  array{monthly_credit_limit?: ?int, idle_minutes?: int, fallback_message?: ?string}  $settings
     * @param  list<string>  $places  the channels it answers in; everywhere else on the account when empty
     *
     * @throws DeploymentRefused
     */
    public function handle(Agent $agent, ChannelAccount $account, ?User $user, array $settings = [], array $places = []): AgentDeployment
    {
        if (! $agent->isPublished()) {
            throw new DeploymentRefused("Publish {$agent->name} before putting it on a channel.");
        }

        if ($account->workspace_id !== $agent->workspace_id) {
            throw new DeploymentRefused('That channel account isn\'t in this workspace.');
        }

        if ($account->destination !== null && $account->destination !== AgentChannelDestination::KEY) {
            throw new DeploymentRefused('That channel account already answers to something else. Remove it there first.');
        }

        $places = array_values(array_unique($places));
        $others = AgentDeployment::query()->where('channel_account_id', $account->id)->get();

        if ($places === [] && $others->contains(fn (AgentDeployment $other): bool => $other->isDefault())) {
            throw new DeploymentRefused('That channel account already has an agent. Give this one its own channels instead.');
        }

        if ($places !== []) {
            $this->checkPlaces($account, $places, $others);
        }

        $deployment = DB::transaction(function () use ($agent, $account, $user, $settings, $places): AgentDeployment {
            $deployment = AgentDeployment::query()->create([...$settings, 'workspace_id' => $agent->workspace_id, 'agent_id' => $agent->id, 'channel_account_id' => $account->id, 'places' => $places === [] ? null : $places, 'created_by' => $user?->id]);

            if ($places === []) {
                $account->update(['destination' => AgentChannelDestination::KEY, 'destination_id' => $deployment->id]);
            }

            return $deployment;
        });

        if ($places === []) {
            dispatch(new RefreshAccountProfileJob($account->id));
        }

        return $deployment;
    }

    /**
     * Refuse channels on an account that can't have them, before it has a default agent, or that another agent already answers.
     *
     * @param  list<string>  $places
     * @param  Collection<int, AgentDeployment>  $others
     *
     * @throws DeploymentRefused
     */
    private function checkPlaces(ChannelAccount $account, array $places, Collection $others): void
    {
        if (! in_array($account->kind, [ChannelKind::Slack, ChannelKind::Teams, ChannelKind::Discord], true)) {
            throw new DeploymentRefused('Only Slack, Teams and Discord accounts can give agents their own channels.');
        }

        if ($others->doesntContain(fn (AgentDeployment $other): bool => $other->isDefault())) {
            throw new DeploymentRefused('Put a default agent on this account first.');
        }

        $taken = array_intersect($places, $others->flatMap(fn (AgentDeployment $other): array => $other->places ?? [])->all());

        if ($taken !== []) {
            throw new DeploymentRefused('Another agent already answers in '.implode(', ', $taken).'.');
        }
    }

    /**
     * Take an agent off its channel account, which goes back to answering no one in particular.
     *
     * @throws DeploymentRefused
     */
    public function remove(AgentDeployment $deployment): void
    {
        if ($deployment->isDefault() && AgentDeployment::query()->where('channel_account_id', $deployment->channel_account_id)->whereKeyNot($deployment->id)->exists()) {
            throw new DeploymentRefused('Other agents answer in some channels of this account. Remove them first.');
        }

        DB::transaction(function () use ($deployment): void {
            ChannelAccount::query()->whereKey($deployment->channel_account_id)->where('destination', AgentChannelDestination::KEY)->where('destination_id', $deployment->id)->update(['destination' => null, 'destination_id' => null]);
            $deployment->delete();
        });

        if ($deployment->isDefault()) {
            dispatch(new RefreshAccountProfileJob($deployment->channel_account_id));
        }
    }
}
