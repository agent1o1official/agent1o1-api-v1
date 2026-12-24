<?php

declare(strict_types=1);

namespace App\Jobs\Channels;

use App\Contracts\Channels\ChannelDriver;
use App\Contracts\Channels\PostsToPlaces;
use App\Contracts\Channels\SendsFiles;
use App\Data\Channels\OutgoingFile;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Models\Artifacts\Artifact;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Services\Channels\ChannelManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Storage;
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

        $memberId = $message->payload['member_id'] ?? null;

        if (is_string($memberId) && $conversation->loadMissing('identity')->identity?->user_id !== $memberId) {
            $message->forceFill(['status' => ChannelMessageStatus::Failed, 'error' => 'The member is no longer linked to this chat.'])->save();

            return;
        }

        $message->increment('attempts');
        $driver = $channels->for($message->account->kind);
        $artifactId = $message->payload['artifact_id'] ?? null;

        if (is_string($artifactId)) {
            $this->sendFile($message, $conversation, $driver, $artifactId);

            return;
        }

        $externalId = $driver->send($conversation, OutgoingMessage::fromArray($message->payload ?? [], $message->id));

        $message->forceFill(['status' => ChannelMessageStatus::Sent, 'external_message_id' => $externalId, 'error' => null])->save();
        $thread = $driver instanceof PostsToPlaces ? $driver->afterFirstPost($conversation, $externalId) : null;
        $conversation->forceFill(['last_outbound_at' => now()])->save();

        if ($thread !== null && ChannelConversation::query()->where('account_id', $conversation->account_id)->where('thread_key', $thread['thread_key'])->doesntExist()) {
            $conversation->forceFill($thread)->save();
        }
    }

    /** Upload a file the message carries, where the service takes it; otherwise it stays in the app. */
    private function sendFile(ChannelMessage $message, ChannelConversation $conversation, ChannelDriver $driver, string $artifactId): void
    {
        $artifact = Artifact::query()->find($artifactId);

        if (! $driver instanceof SendsFiles || ! $artifact instanceof Artifact || ! $driver->canSendFile($artifact->size)) {
            $message->forceFill(['status' => ChannelMessageStatus::Failed, 'error' => 'This service can\'t take the file; it stays in the app.'])->save();

            return;
        }

        $externalId = $driver->sendFile($conversation, new OutgoingFile($artifact->filename, $artifact->mime_type, (string) Storage::disk($artifact->disk)->get($artifact->path)));
        $message->forceFill(['status' => ChannelMessageStatus::Sent, 'external_message_id' => $externalId, 'error' => null])->save();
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
