<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Channels\MessageDirection;
use App\Jobs\Channels\SendChannelMessageJob;
use App\Models\Artifacts\Artifact;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use Illuminate\Support\Str;

/**
 * Send messages into conversations: each is logged first, then sent on the queue with retries, at most once per idempotency key.
 */
final readonly class ChannelOutbox
{
    /**
     * Queue a message, getting its log entry; a key already used returns the first send.
     *
     * A message meant for one member carries them, so it is held back if they have unlinked from the chat by the time it would go.
     */
    public function send(ChannelConversation $conversation, OutgoingMessage $message, ?string $idempotencyKey = null, ?string $forMemberId = null): ChannelMessage
    {
        $logged = ChannelMessage::query()->firstOrCreate(
            ['idempotency_key' => 'out:'.($idempotencyKey ?? (string) Str::uuid7())],
            [
                'account_id' => $conversation->account_id,
                'conversation_id' => $conversation->id,
                'direction' => MessageDirection::Outbound,
                'status' => ChannelMessageStatus::Queued,
                'text' => $message->text,
                'payload' => [...$message->toArray(), ...($forMemberId === null ? [] : ['member_id' => $forMemberId])],
            ],
        );

        if ($logged->wasRecentlyCreated) {
            dispatch(new SendChannelMessageJob($logged->id))->afterCommit();
        }

        return $logged;
    }

    /**
     * Queue files after a reply, one message each, where the service takes files; each is sent once per key.
     *
     * @param  list<Artifact>  $files
     */
    public function sendFiles(ChannelConversation $conversation, array $files, string $idempotencyKey, ?string $forMemberId = null): void
    {
        foreach ($files as $file) {
            $logged = ChannelMessage::query()->firstOrCreate(
                ['idempotency_key' => "out:{$idempotencyKey}:file:{$file->group_id}"],
                [
                    'account_id' => $conversation->account_id,
                    'conversation_id' => $conversation->id,
                    'direction' => MessageDirection::Outbound,
                    'status' => ChannelMessageStatus::Queued,
                    'text' => $file->filename,
                    'payload' => ['text' => '', 'buttons' => [], 'artifact_id' => $file->id, ...($forMemberId === null ? [] : ['member_id' => $forMemberId])],
                ],
            );

            if ($logged->wasRecentlyCreated) {
                dispatch(new SendChannelMessageJob($logged->id))->afterCommit();
            }
        }
    }
}
