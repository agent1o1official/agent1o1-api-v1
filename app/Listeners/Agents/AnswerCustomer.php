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
use App\Models\Runtime\Turn;
use App\Services\Agents\AgentHost;
use App\Services\Channels\ChannelOutbox;
use App\Services\Channels\LiveReplies;
use App\Services\Runtime\TurnFiles;

/** When a deployed agent finishes a turn, send its reply and the files it made to the customer; a failed turn sends the fallback message. */
final readonly class AnswerCustomer
{
    private const string STEP_LIMIT_NOTE = '_I ran out of steps before finishing. Reply "continue" to let me carry on._';

    public function __construct(private ReplyToCustomer $reply, private LiveReplies $live, private ChannelOutbox $outbox, private TurnFiles $files) {}

    /** Handle the event. */
    public function handle(TurnFinished $event): void
    {
        $turn = $event->turn;
        $session = $turn->loadMissing('session')->session;

        if ($session->host !== AgentHost::KEY || $turn->status === TurnStatus::Running) {
            return;
        }

        $conversation = AgentConversation::query()->with(['channelConversation', 'deployment'])->whereIn('source', [ConversationSource::Channel, ConversationSource::Trigger])->whereNotNull('channel_conversation_id')->find($session->host_id);

        if (! $conversation instanceof AgentConversation) {
            return;
        }

        if ($turn->status === TurnStatus::Cancelled) {
            if ($conversation->channelConversation !== null) {
                $this->live->cancel($conversation->channelConversation, "agent:{$turn->id}");
            }

            return;
        }

        $text = $turn->status === TurnStatus::Failed
            ? ($conversation->deployment->fallback_message ?? ReceiveCustomerMessage::DEFAULT_FALLBACK)
            : $this->answer($turn);

        $channel = $conversation->channelConversation;

        if ($channel === null || trim($text) === '' || ! $this->live->finish($channel, "agent:{$turn->id}", $text)) {
            $this->reply->handle($conversation, $text, "agent:{$turn->id}");
        }

        if ($channel !== null && $turn->status !== TurnStatus::Failed) {
            $this->outbox->sendFiles($channel, $this->files->of($turn), "agent:{$turn->id}");
        }
    }

    /** Get the reply without its source numbers, which a chat app has nothing to show for, and with how to carry on when it ran out of steps. */
    private function answer(Turn $turn): string
    {
        $message = Message::query()->find($turn->reply_message_id);
        $text = $message->content ?? '';

        $text = ($message->citations ?? []) === [] ? $text : (string) preg_replace('/ ?(?:\[\d+\])+/', '', $text);

        return $message?->reachedStepLimit() === true ? trim($text."\n\n".self::STEP_LIMIT_NOTE) : $text;
    }
}
