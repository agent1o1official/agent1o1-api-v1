<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\Permission;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentDeployment;
use App\Models\Agents\AgentPlaceChoice;
use App\Models\Auth\User;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\ChannelOutbox;
use App\Services\Channels\Drivers\SlackDriver;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Pick who answers from inside Slack, Teams or Discord: "use Sales bot" puts that agent in the channel, "clear" goes back to the deployed one, "agents" lists them,
 * and "ask Sales bot: ..." hands one message to another agent without switching.
 *
 * Only a member who manages agents can switch, and only a member who may chat
 * with agents can ask; from anyone else the words are an ordinary message, so
 * a customer who writes "use my coupon" gets an answer.
 */
final readonly class PlaceCommands
{
    private const array KINDS = [ChannelKind::Slack, ChannelKind::Teams, ChannelKind::Discord];

    public function __construct(private ChannelManager $channels, private ChannelOutbox $outbox) {}

    /** Carry out a command; false when the message isn't one. */
    public function handle(AgentDeployment $deployment, ChannelConversation $conversation, ChannelMessage $message, InboundMessage $inbound): bool
    {
        $place = $this->place($conversation);

        if ($place === null || preg_match('/^(use\s+(?<agent>.+)|clear|agents)$/iu', trim($inbound->text), $match) !== 1) {
            return false;
        }

        $member = $this->member($conversation, $inbound);

        if (! $member instanceof User || ! ($deployment->workspace->roleOf($member)?->has(Permission::AgentManage) ?? false)) {
            return false;
        }

        $reply = match (true) {
            isset($match['agent']) => $this->use($deployment, $place, $match['agent'], $member),
            mb_strtolower($match[1]) === 'clear' => $this->clear($deployment, $place),
            default => $this->list($deployment, $place),
        };

        if ($reply !== null) {
            $this->outbox->send($conversation, new OutgoingMessage($reply), "agent-command:{$message->id}");
        }

        return $reply !== null;
    }

    /**
     * Read "ask <agent> <message>" from a member who may chat with agents: the agent asked and what to ask it, or null when it isn't that.
     *
     * @return ?array{agent: Agent, text: string}
     */
    public function asked(AgentDeployment $deployment, ChannelConversation $conversation, InboundMessage $inbound): ?array
    {
        if ($this->place($conversation) === null || preg_match('/^ask\s+(?<rest>.+)$/isu', trim($inbound->text), $match) !== 1) {
            return null;
        }

        $rest = $match['rest'];
        $agents = $this->published($deployment)->sortByDesc(fn (Agent $agent): int => mb_strlen($agent->name));
        $agent = $agents->first(fn (Agent $agent): bool => $this->startsWithName($rest, $agent->name) || $this->startsWithName($rest, $agent->slug));

        if (! $agent instanceof Agent) {
            return null;
        }

        $name = $this->startsWithName($rest, $agent->name) ? $agent->name : $agent->slug;
        $text = trim(ltrim(mb_substr($rest, mb_strlen($name)), " \t:,-"));
        $member = $this->member($conversation, $inbound);

        if ($text === '' || ! $member instanceof User || ! ($deployment->workspace->roleOf($member)?->has(Permission::AgentChat) ?? false)) {
            return null;
        }

        return ['agent' => $agent, 'text' => $text];
    }

    /** Determine whether text starts with an agent's name as a whole word. */
    private function startsWithName(string $text, string $name): bool
    {
        $length = mb_strlen($name);

        return $length > 0 && mb_strtolower(mb_substr($text, 0, $length)) === mb_strtolower($name) && preg_match('/^($|[\s:,-])/u', mb_substr($text, $length)) === 1;
    }

    /** Get the agent answering in a conversation's place: the one picked there, else the deployed one. */
    public function agentFor(AgentDeployment $deployment, ChannelConversation $conversation): Agent
    {
        $place = $this->place($conversation);
        $chosen = $place === null ? null : AgentPlaceChoice::query()->with('agent')->where('channel_account_id', $deployment->channel_account_id)->where('place', $place)->first()?->agent;

        return $chosen instanceof Agent && $chosen->isPublished() ? $chosen : $deployment->agent;
    }

    /** Get the place a conversation is in, on the services that have several. */
    private function place(ChannelConversation $conversation): ?string
    {
        $context = $conversation->context ?? [];
        $place = Cast::string($context['channel'] ?? $context['channel_id'] ?? $context['conversation_id'] ?? '');

        return in_array($conversation->account->kind, self::KINDS, true) && $place !== '' ? Str::before($place, ';messageid=') : null;
    }

    /** Put an agent in the place; null when no agent has that name, so the words are an ordinary message. */
    private function use(AgentDeployment $deployment, string $place, string $name, User $member): ?string
    {
        $name = mb_strtolower(trim($name, " \t\"'“”"));
        $agent = $this->published($deployment)->first(fn (Agent $agent): bool => mb_strtolower($agent->name) === $name || $agent->slug === $name);

        if (! $agent instanceof Agent) {
            return null;
        }

        AgentPlaceChoice::query()->updateOrCreate(['channel_account_id' => $deployment->channel_account_id, 'place' => $place], ['agent_id' => $agent->id, 'chosen_by' => $member->id]);

        return "{$agent->name} answers here from now on.";
    }

    /** Go back to the deployed agent. */
    private function clear(AgentDeployment $deployment, string $place): string
    {
        AgentPlaceChoice::query()->where('channel_account_id', $deployment->channel_account_id)->where('place', $place)->delete();

        return "{$deployment->agent->name} answers here again.";
    }

    /** List the agents that can answer, and who does. */
    private function list(AgentDeployment $deployment, string $place): string
    {
        $chosen = AgentPlaceChoice::query()->where('channel_account_id', $deployment->channel_account_id)->where('place', $place)->value('agent_id') ?? $deployment->agent_id;

        return "Agents that can answer here:\n".$this->published($deployment)->map(fn (Agent $agent): string => "- {$agent->name}".($agent->id === $chosen ? ' (answering now)' : ''))->implode("\n")."\nSay \"use\" and a name to switch, or \"ask\" and a name to ask one question.";
    }

    /**
     * Get the workspace's published agents.
     *
     * @return Collection<int, Agent>
     */
    private function published(AgentDeployment $deployment): Collection
    {
        return Agent::query()->where('workspace_id', $deployment->workspace_id)->whereNotNull('current_version_id')->when(true, fn (Builder $query): Builder => $query->orderBy('name'))->get();
    }

    /** Find the member who wrote: linked to the sender, or by the email Slack shares. */
    private function member(ChannelConversation $conversation, InboundMessage $inbound): ?User
    {
        $driver = $this->channels->for($conversation->account->kind);

        return $conversation->identity->user ?? ($driver instanceof SlackDriver ? $driver->memberFor($conversation->account, $inbound->externalUserId) : null);
    }
}
