<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Channels\MessageDirection;
use App\Jobs\Channels\SendChannelMessageJob;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use Illuminate\Support\Str;

/**
 * Send messages into conversations: each is logged first, then sent on the queue with retries, at most once per idempotency key.
 */
final readonly class ChannelOutbox
{
    /** Queue a message, getting its log entry; a key already used returns the first send. */
    public function send(ChannelConversation $conversation, OutgoingMessage $message, ?string $idempotencyKey = null): ChannelMessage
    {
        $logged = ChannelMessage::query()->firstOrCreate(
            ['idempotency_key' => 'out:'.($idempotencyKey ?? (string) Str::uuid7())],
            [
                'account_id' => $conversation->account_id,
                'conversation_id' => $conversation->id,
                'direction' => MessageDirection::Outbound,
                'status' => ChannelMessageStatus::Queued,
                'text' => $message->text,
                'payload' => $message->toArray(),
            ],
        );

        if ($logged->wasRecentlyCreated) {
            dispatch(new SendChannelMessageJob($logged->id))->afterCommit();
        }

        return $logged;
    }
}
