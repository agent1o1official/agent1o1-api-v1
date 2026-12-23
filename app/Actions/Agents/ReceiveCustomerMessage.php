<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Actions\Artifacts\LinkFilesToSession;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Agents\ConversationSource;
use App\Enums\Agents\DeploymentStatus;
use App\Enums\Runtime\MessageRole;
use App\Events\Agents\CustomerWroteDuringHandoff;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentDeployment;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Services\Agents\PlaceCommands;
use App\Services\Channels\ChannelFiles;
use App\Services\Channels\ChannelOutbox;
use App\Services\Channels\ThreadHistory;
use Illuminate\Database\Eloquent\Builder;

/**
 * The way in for customers: a message on a deployed agent's channel continues that customer's conversation, or starts one on the latest published version after a quiet spell or once they asked to start afresh.
 *
 * While a person has the conversation, the message goes to them instead of
 * the agent. A paused deployment, or an agent in the
 * trash, stays silent; one past its monthly credits, or a
 * workspace out of credits, answers with the fallback message instead. An agent
 * brought into a thread midway reads what was said there before.
 */
final readonly class ReceiveCustomerMessage
{
    public const string DEFAULT_FALLBACK = 'Sorry, we can\'t answer right now. Please try again later.';

    public function __construct(
        private StartAgentConversation $start,
        private SendAgentMessage $send,
        private ChannelOutbox $outbox,
        private PlaceCommands $places,
        private ChannelFiles $files,
        private ThreadHistory $threadHistory,
        private LinkFilesToSession $linkFiles,
    ) {}

    /** Receive it. */
    public function handle(AgentDeployment $deployment, ChannelConversation $channel, ChannelMessage $message, InboundMessage $inbound): void
    {
        if ($deployment->status !== DeploymentStatus::Active || (trim($inbound->text) === '' && $inbound->files === [])) {
            return;
        }

        $overLimit = $deployment->isOverLimit();

        if ($overLimit && ! $this->hasHandoff($deployment, $channel)) {
            $this->fallback($deployment, $channel, $message);

            return;
        }

        $asked = $this->places->asked($deployment, $channel, $inbound);
        $agent = $asked['agent'] ?? $this->places->agentFor($deployment, $channel);

        if ($agent->trashed() && ! AgentConversation::query()->where('channel_conversation_id', $channel->id)->whereNotNull('handed_off_at')->exists()) {
            $this->fallback($deployment, $channel, $message);

            return;
        }

        $files = $overLimit ? null : $this->files->collect($channel, $inbound, $channel->identity?->user);
        $text = $files?->text($asked['text'] ?? $inbound->text, namesFiles: true) ?? trim($asked['text'] ?? $inbound->text);

        if ($text === '') {
            return;
        }

        $isNewHere = ! AgentConversation::query()->where('channel_conversation_id', $channel->id)->where('agent_id', $agent->id)->exists();
        $conversation = $this->conversation($deployment, $agent, $channel, $inbound);

        if ($conversation->isHandedOff()) {
            $conversation->runtimeSession?->messages()->create(['role' => MessageRole::User, 'content' => $text, 'attachments' => array_keys($files->files ?? []) ?: null, 'meta' => ['handoff' => true]]);

            if ($conversation->runtime_session_id !== null) {
                $this->linkFiles->handle($conversation->workspace_id, $conversation->runtime_session_id, $conversation->user_id, array_keys($files->files ?? []));
            }

            $conversation->forceFill(['last_message_at' => now()])->save();
            event(new CustomerWroteDuringHandoff($conversation, $text));

            return;
        }

        try {
            $this->send->handle($conversation, $isNewHere ? $this->threadHistory->addTo($text, $channel, $inbound) : $text, attachments: [...$inbound->attachments, ...array_keys($files->files ?? [])]);
        } catch (InsufficientCredits) {
            $this->fallback($deployment, $channel, $message);
        }
    }

    /** Determine whether a person has the customer's conversation, which still reaches them when the agent is out of credits. */
    private function hasHandoff(AgentDeployment $deployment, ChannelConversation $channel): bool
    {
        return AgentConversation::query()->where('deployment_id', $deployment->id)->where('channel_conversation_id', $channel->id)->whereNotNull('handed_off_at')->exists();
    }

    /** Find the customer's ongoing conversation, or start one on the agent's published version. */
    private function conversation(AgentDeployment $deployment, Agent $agent, ChannelConversation $channel, InboundMessage $inbound): AgentConversation
    {
        $ongoing = AgentConversation::query()
            ->where(fn (Builder $query): Builder => $query->where('agent_id', $agent->id)->orWhere('source', ConversationSource::Trigger))
            ->where('deployment_id', $deployment->id)
            ->where('channel_conversation_id', $channel->id)
            ->where(fn (Builder $query): Builder => $query->whereNotNull('handed_off_at')->orWhere(fn (Builder $query): Builder => $query->whereNull('ended_at')->where('last_message_at', '>=', now()->subMinutes($deployment->idle_minutes))))
            ->latest('last_message_at')
            ->first();

        if ($ongoing instanceof AgentConversation) {
            return $ongoing;
        }

        $conversation = $this->start->handle($agent, $channel->identity?->user, ConversationSource::Channel, title: $inbound->displayName ?? $channel->account->name);
        $conversation->forceFill(['deployment_id' => $deployment->id, 'channel_conversation_id' => $channel->id])->save();

        return $conversation;
    }

    /** Answer with the deployment's fallback message. */
    private function fallback(AgentDeployment $deployment, ChannelConversation $channel, ChannelMessage $message): void
    {
        $this->outbox->send($channel, new OutgoingMessage($deployment->fallback_message ?? self::DEFAULT_FALLBACK), "agent-fallback:{$message->id}");
    }
}
