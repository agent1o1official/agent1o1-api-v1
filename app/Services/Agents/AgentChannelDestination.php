<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Actions\Agents\EndCustomerConversations;
use App\Actions\Agents\ReceiveCustomerMessage;
use App\Actions\Runtime\StopSessions;
use App\Contracts\Channels\ChannelDestination;
use App\Contracts\Channels\DescribesAccount;
use App\Contracts\Channels\StartsAfresh;
use App\Contracts\Channels\StopsReplies;
use App\Contracts\Channels\SuggestsNames;
use App\Data\Channels\AccountProfile;
use App\Data\Channels\InboundMessage;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentDeployment;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Services\Integrations\Nodes\Cast;

/** Deployed agents as where a channel account's messages go: the account names its deployment. */
final readonly class AgentChannelDestination implements ChannelDestination, DescribesAccount, StartsAfresh, StopsReplies, SuggestsNames
{
    public const string KEY = 'agent';

    public function __construct(private ReceiveCustomerMessage $receive, private PlaceCommands $commands, private ChatApprovals $approvals, private StopSessions $stopSessions, private EndCustomerConversations $endConversations) {}

    /** Get the key accounts name it by. */
    public function key(): string
    {
        return self::KEY;
    }

    /** Present the account as its default agent, by the agent's name and description. */
    public function profile(ChannelAccount $account): ?AccountProfile
    {
        $agent = $account->destination_id === null ? null : AgentDeployment::query()->with('agent')->where('workspace_id', $account->workspace_id)->find($account->destination_id)?->agent;

        return $agent instanceof Agent ? new AccountProfile($agent->name, $agent->description) : null;
    }

    /** Stop the agent's reply in this conversation. */
    public function stop(ChannelConversation $conversation): bool
    {
        $sessions = AgentConversation::query()->where('channel_conversation_id', $conversation->id)->whereNotNull('runtime_session_id')->pluck('runtime_session_id')->all();

        return $this->stopSessions->handle(Cast::strings($sessions)) > 0;
    }

    /** End the customer's conversations here, unless a person has one. */
    public function startAfresh(ChannelConversation $conversation): bool
    {
        return $this->endConversations->handle($conversation);
    }

    /**
     * Get the workspace's published agents whose names contain what was typed, for picking one in a channel.
     *
     * @return list<string>
     */
    public function suggestNames(ChannelAccount $account, string $typed): array
    {
        $typed = trim($typed);
        $names = Cast::strings(Agent::query()->where('workspace_id', $account->workspace_id)->whereNotNull('current_version_id')->orderBy('name')->pluck('name')->all());

        return array_slice(array_values(array_filter($names, fn (string $name): bool => $typed === '' || mb_stripos($name, $typed) !== false)), 0, 25);
    }

    /** Hand a customer's message to the account's deployed agent. */
    public function receive(ChannelConversation $conversation, ChannelMessage $message, InboundMessage $inbound): void
    {
        if ($this->approvals->handle($conversation, $message, $inbound)) {
            return;
        }

        $deployment = $this->deploymentFor($conversation);

        if ($deployment instanceof AgentDeployment && ! $this->commands->handle($deployment, $conversation, $message, $inbound)) {
            $this->receive->handle($deployment, $conversation, $message, $inbound);
        }
    }

    /** Get the deployment that answers a conversation: the one given its channel, else the one it names, else the account's default. */
    private function deploymentFor(ChannelConversation $conversation): ?AgentDeployment
    {
        $place = $this->commands->place($conversation);
        $scoped = $place === null ? null : AgentDeployment::query()->with('agent')->where('channel_account_id', $conversation->account_id)->whereJsonContains('places', $place)->first();

        return $scoped ?? $this->named($conversation) ?? $this->accountDefault($conversation);
    }

    /** Get the deployment the conversation names, which is gone once it has been removed. */
    private function named(ChannelConversation $conversation): ?AgentDeployment
    {
        return $conversation->destination_id === null ? null : AgentDeployment::query()->with('agent')->where('workspace_id', $conversation->account->workspace_id)->find($conversation->destination_id);
    }

    /** Get the account's current default, for a conversation whose own deployment was removed or never named one. */
    private function accountDefault(ChannelConversation $conversation): ?AgentDeployment
    {
        $account = $conversation->account;

        return $account->destination === self::KEY && $account->destination_id !== null ? AgentDeployment::query()->with('agent')->where('workspace_id', $account->workspace_id)->find($account->destination_id) : null;
    }
}
