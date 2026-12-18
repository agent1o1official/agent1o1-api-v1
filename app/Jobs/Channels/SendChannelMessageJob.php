<?php

declare(strict_types=1);

namespace App\Jobs\Channels;

use App\Contracts\Channels\PostsToPlaces;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Services\Channels\ChannelManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/** Send one logged message through its service's driver, retrying a few times before marking it failed. */
#[Timeout(55)]
#[Tries(4)]
#[Backoff([10, 60, 300])]
final class SendChannelMessageJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $messageId)
    {
        $lane = config('queue.lanes.channels');
        $this->onQueue(is_string($lane) ? $lane : null);
    }

    /** Send it, unless it was already sent or its account is paused. */
    public function handle(ChannelManager $channels): void
    {
        $message = ChannelMessage::query()->with(['account', 'conversation'])->find($this->messageId);

        $conversation = $message?->conversation;

        if (! $message instanceof ChannelMessage || $message->status !== ChannelMessageStatus::Queued || ! $conversation instanceof ChannelConversation) {
            return;
        }

        if (! $message->account->isActive()) {
            $message->forceFill(['status' => ChannelMessageStatus::Failed, 'error' => 'The account is paused.'])->save();

            return;
        }

        $message->increment('attempts');
        $driver = $channels->for($message->account->kind);
        $externalId = $driver->send($conversation, OutgoingMessage::fromArray($message->payload ?? []));

        $message->forceFill(['status' => ChannelMessageStatus::Sent, 'external_message_id' => $externalId, 'error' => null])->save();
        $thread = $driver instanceof PostsToPlaces ? $driver->afterFirstPost($conversation, $externalId) : null;
        $conversation->forceFill(['last_outbound_at' => now()])->save();

        if ($thread !== null && ChannelConversation::query()->where('account_id', $conversation->account_id)->where('thread_key', $thread['thread_key'])->doesntExist()) {
            $conversation->forceFill($thread)->save();
        }
    }

    /** Mark the message failed once the retries are used up. */
    public function failed(?Throwable $exception): void
    {
        ChannelMessage::query()->whereKey($this->messageId)->where('status', ChannelMessageStatus::Queued)->update([
            'status' => ChannelMessageStatus::Failed,
            'error' => mb_substr($exception?->getMessage() ?? 'Sending failed.', 0, 1000),
            'updated_at' => now(),
        ]);
    }
}
