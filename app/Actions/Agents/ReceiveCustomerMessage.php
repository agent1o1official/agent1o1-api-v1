<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Agents\ConversationSource;
use App\Enums\Agents\DeploymentStatus;
use App\Enums\Runtime\MessageRole;
use App\Events\Agents\CustomerWroteDuringHandoff;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentDeployment;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Services\Agents\PlaceCommands;
use App\Services\Channels\ChannelOutbox;
use Illuminate\Database\Eloquent\Builder;

/**
 * The way in for customers: a message on a deployed agent's channel continues that customer's conversation, or starts one on the latest published version after a quiet spell.
 *
 * While a person has the conversation, the message goes to them instead of
 * the agent. A paused deployment stays silent; one past its monthly credits, or a
 * workspace out of credits, answers with the fallback message instead.
 */
final readonly class ReceiveCustomerMessage
{
    public const string DEFAULT_FALLBACK = 'Sorry, we can\'t answer right now. Please try again later.';

    public function __construct(
        private StartAgentConversation $start,
        private SendAgentMessage $send,
        private ChannelOutbox $outbox,
        private PlaceCommands $places,
    ) {}

    /** Receive it. */
    public function handle(AgentDeployment $deployment, ChannelConversation $channel, ChannelMessage $message, InboundMessage $inbound): void
    {
        if ($deployment->status !== DeploymentStatus::Active || trim($inbound->text) === '') {
            return;
        }

        if ($deployment->isOverLimit()) {
            $this->fallback($deployment, $channel, $message);

            return;
        }

        $conversation = $this->conversation($deployment, $channel, $inbound);

        if ($conversation->isHandedOff()) {
            $conversation->runtimeSession?->messages()->create(['role' => MessageRole::User, 'content' => $inbound->text]);
            $conversation->forceFill(['last_message_at' => now()])->save();
            event(new CustomerWroteDuringHandoff($conversation, $inbound->text));

            return;
        }

        try {
            $this->send->handle($conversation, $inbound->text, attachments: $inbound->attachments);
        } catch (InsufficientCredits) {
            $this->fallback($deployment, $channel, $message);
        }
    }

    /** Find the customer's ongoing conversation, or start one on the agent's published version. */
    private function conversation(AgentDeployment $deployment, ChannelConversation $channel, InboundMessage $inbound): AgentConversation
    {
        $agent = $this->places->agentFor($deployment, $channel);
        $ongoing = AgentConversation::query()
            ->where(fn (Builder $query): Builder => $query->where('agent_id', $agent->id)->orWhere('source', ConversationSource::Trigger))
            ->where('deployment_id', $deployment->id)
            ->where('channel_conversation_id', $channel->id)
            ->where(fn (Builder $query): Builder => $query->whereNotNull('handed_off_at')->orWhere('last_message_at', '>=', now()->subMinutes($deployment->idle_minutes)))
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
