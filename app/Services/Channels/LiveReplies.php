<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Contracts\Channels\EditsMessages;
use App\Contracts\Channels\StreamsMessages;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelMessageStatus;
use App\Enums\Channels\MessageDirection;
use App\Jobs\Channels\ShowLiveReplyJob;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Show a reply in its channel while it is written: the first words post a message, which is then changed every couple of seconds until the finished reply replaces it.
 *
 * Where the service streams replies itself (Slack in a thread), the first
 * words start a stream instead, each change adds what is new, and the
 * finished reply ends it; when the stream can't start, the message is used.
 *
 * Text is gathered here as it comes. Changes and the finish share a lock, so a
 * late change can't overwrite the finished reply. Anything that goes wrong
 * leaves the finished reply to be sent the ordinary way.
 */
final readonly class LiveReplies
{
    private const int EVERY_SECONDS = 2;

    private const int KEPT_SECONDS = 3600;

    /** A shorter reply is done before anyone could watch it being written. */
    private const int MIN_CHARS = 400;

    /** The most a stream's end may add; a longer finished reply replaces the streamed one. */
    private const int MAX_STREAM_END = 8000;

    public function __construct(private ChannelManager $channels) {}

    /** Add text to a reply, showing it when it is time. */
    public function append(ChannelConversation $conversation, string $key, string $text): void
    {
        if (! $this->canShow($conversation)) {
            return;
        }

        $soFar = Cast::string(Cache::get("live-reply:{$key}:text")).$text;
        Cache::put("live-reply:{$key}:text", $soFar, self::KEPT_SECONDS);

        if (mb_strlen($soFar) >= self::MIN_CHARS && Cache::add("live-reply:{$key}:shown", true, self::EVERY_SECONDS)) {
            dispatch(new ShowLiveReplyJob($conversation->id, $key));
        }
    }

    /** Post what there is so far, or change the message already posted. */
    public function show(ChannelConversation $conversation, string $key): void
    {
        Cache::lock("live-reply:{$key}:lock", 30)->get(function () use ($conversation, $key): void {
            $text = trim(Cast::string(Cache::get("live-reply:{$key}:text")));
            $driver = $this->driver($conversation);

            if (! $driver instanceof EditsMessages || $text === '' || Cache::has("live-reply:{$key}:done")) {
                return;
            }

            $posted = Cast::string(Cache::get("live-reply:{$key}:message"));
            $streamed = Cache::get("live-reply:{$key}:streamed");

            try {
                if ($posted !== '' && is_string($streamed)) {
                    $this->appendStream($conversation, $key, $posted, $streamed, $text);
                } elseif ($posted === '' && ($stream = $this->startStream($conversation, $text)) !== null) {
                    Cache::put("live-reply:{$key}:message", $stream, self::KEPT_SECONDS);
                    Cache::put("live-reply:{$key}:streamed", $text, self::KEPT_SECONDS);
                } elseif ($posted === '') {
                    Cache::put("live-reply:{$key}:message", $this->channels->for($conversation->account->kind)->send($conversation, new OutgoingMessage("{$text} …")), self::KEPT_SECONDS);
                } else {
                    $driver->edit($conversation, $posted, "{$text} …");
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    /** Put the finished reply in place of what was shown and log it; false when nothing was shown, so it still has to be sent. */
    public function finish(ChannelConversation $conversation, string $key, string $text): bool
    {
        return (bool) Cache::lock("live-reply:{$key}:lock", 30)->block(20, function () use ($conversation, $key, $text): bool {
            Cache::put("live-reply:{$key}:done", true, self::KEPT_SECONDS);
            $posted = Cast::string(Cache::pull("live-reply:{$key}:message"));
            $streamed = Cache::pull("live-reply:{$key}:streamed");
            $driver = $this->driver($conversation);

            if ($posted === '' || ! $driver instanceof EditsMessages) {
                return false;
            }

            try {
                if (is_string($streamed) && $driver instanceof StreamsMessages) {
                    $this->stopStream($driver, $conversation, $posted, $streamed, $text);
                } else {
                    $driver->edit($conversation, $posted, $text);
                }
            } catch (Throwable $exception) {
                report($exception);

                return false;
            }

            ChannelMessage::query()->firstOrCreate(['idempotency_key' => "out:{$key}"], [
                'account_id' => $conversation->account_id,
                'conversation_id' => $conversation->id,
                'direction' => MessageDirection::Outbound,
                'status' => ChannelMessageStatus::Sent,
                'external_message_id' => $posted,
                'text' => $text,
                'payload' => new OutgoingMessage($text)->toArray(),
            ]);
            $conversation->forceFill(['last_outbound_at' => now()])->save();

            return true;
        });
    }

    /** Close a reply that was cancelled: forget what was held back, show nothing more, and end an open stream once. */
    public function cancel(ChannelConversation $conversation, string $key): void
    {
        Cache::lock("live-reply:{$key}:lock", 30)->block(20, function () use ($conversation, $key): void {
            if (Cache::has("live-reply:{$key}:done")) {
                return;
            }

            Cache::put("live-reply:{$key}:done", true, self::KEPT_SECONDS);
            Cache::forget("live-reply:{$key}:text");
            $posted = Cast::string(Cache::pull("live-reply:{$key}:message"));
            $streamed = Cache::pull("live-reply:{$key}:streamed");
            $driver = $this->driver($conversation);

            if ($posted === '' || ! is_string($streamed) || ! $driver instanceof StreamsMessages) {
                return;
            }

            try {
                $driver->stopStream($conversation, $posted);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    /** Start a stream where the service streams replies itself; null to show the reply as a message instead. */
    private function startStream(ChannelConversation $conversation, string $text): ?string
    {
        $driver = $this->channels->for($conversation->account->kind);

        if (! $driver instanceof StreamsMessages) {
            return null;
        }

        try {
            return $driver->startStream($conversation, $text);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /** Add to a stream what the reply gained since it was last shown. */
    private function appendStream(ChannelConversation $conversation, string $key, string $stream, string $streamed, string $text): void
    {
        $driver = $this->channels->for($conversation->account->kind);

        if (! $driver instanceof StreamsMessages || ! str_starts_with($text, $streamed) || strlen($text) === strlen($streamed)) {
            return;
        }

        $driver->appendStream($conversation, $stream, substr($text, strlen($streamed)));
        Cache::put("live-reply:{$key}:streamed", $text, self::KEPT_SECONDS);
    }

    /** End a stream with the rest of the finished reply, or put the finished reply in its place when it doesn't carry on from what was streamed. */
    private function stopStream(StreamsMessages&EditsMessages $driver, ChannelConversation $conversation, string $stream, string $streamed, string $text): void
    {
        $rest = str_starts_with($text, $streamed) ? substr($text, strlen($streamed)) : null;

        if ($rest !== null && strlen($rest) <= self::MAX_STREAM_END) {
            $driver->stopStream($conversation, $stream, $rest);

            return;
        }

        $driver->stopStream($conversation, $stream);
        $driver->edit($conversation, $stream, $text);
    }

    /** Determine whether replies there can be shown live; not one that opens its own thread, whose replies follow the finished post. */
    private function canShow(ChannelConversation $conversation): bool
    {
        return $conversation->account->isActive() && ($conversation->account->settings['live_replies'] ?? true) !== false && ! isset($conversation->context['opens_thread']) && $this->driver($conversation) instanceof EditsMessages;
    }

    /** Get the service's driver, when it can change messages. */
    private function driver(ChannelConversation $conversation): ?EditsMessages
    {
        $driver = $this->channels->for($conversation->account->kind);

        return $driver instanceof EditsMessages ? $driver : null;
    }
}
