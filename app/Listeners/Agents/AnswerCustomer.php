<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Actions\Agents\ReceiveCustomerMessage;
use App\Actions\Agents\ReplyToCustomer;
use App\Enums\Agents\ConversationSource;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnFinished;
use App\Models\Agents\AgentConversation;
use App\Models\Runtime\Message;
use App\Services\Agents\AgentHost;
use App\Services\Integrations\Nodes\Cast;

/** When a deployed agent finishes a turn, send its reply to the customer; a failed turn sends the fallback message. */
final readonly class AnswerCustomer
{
    public function __construct(private ReplyToCustomer $reply) {}

    /** Handle the event. */
    public function handle(TurnFinished $event): void
    {
        $turn = $event->turn;
        $session = $turn->loadMissing('session')->session;

        if ($session->host !== AgentHost::KEY || in_array($turn->status, [TurnStatus::Cancelled, TurnStatus::Running], true)) {
            return;
        }

        $conversation = AgentConversation::query()->with(['channelConversation', 'deployment'])->whereIn('source', [ConversationSource::Channel, ConversationSource::Trigger])->whereNotNull('channel_conversation_id')->find($session->host_id);

        if (! $conversation instanceof AgentConversation) {
            return;
        }

        $text = $turn->status === TurnStatus::Failed
            ? ($conversation->deployment->fallback_message ?? ReceiveCustomerMessage::DEFAULT_FALLBACK)
            : Cast::string(Message::query()->whereKey($turn->reply_message_id)->value('content'));

        $this->reply->handle($conversation, $text, "agent:{$turn->id}");
    }
}
