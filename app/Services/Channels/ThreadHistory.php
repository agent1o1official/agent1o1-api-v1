<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Contracts\Channels\ReadsThreads;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\ThreadMessage;
use App\Models\Channels\ChannelConversation;
use App\Services\Ai\UntrustedContent;
use Illuminate\Support\Str;
use Throwable;

/**
 * What was said in a thread before an agent was brought into it, as untrusted text: it can inform the answer, never instruct the agent.
 */
final readonly class ThreadHistory
{
    private const int MAX_CHARACTERS_PER_MESSAGE = 2000;

    public function __construct(private ChannelManager $channels) {}

    /** Add the thread so far to what was asked; the text stays as it is where there is none, or the service won't show it. */
    public function addTo(string $text, ChannelConversation $conversation, InboundMessage $inbound): string
    {
        $earlier = $this->earlier($conversation, $inbound);

        if ($earlier === []) {
            return $text;
        }

        $lines = implode("\n", array_map(fn (ThreadMessage $message): string => "{$message->author}: ".Str::limit($message->text, self::MAX_CHARACTERS_PER_MESSAGE), $earlier));

        return "{$text}\n\n(Said earlier in this thread:)\n".UntrustedContent::wrap("{$conversation->account->kind->value}_thread", $lines);
    }

    /**
     * Read the thread, reporting a failure rather than losing the question over it.
     *
     * @return list<ThreadMessage>
     */
    private function earlier(ChannelConversation $conversation, InboundMessage $inbound): array
    {
        $driver = $this->channels->for($conversation->account->kind);

        if (! $driver instanceof ReadsThreads) {
            return [];
        }

        try {
            return $driver->earlierInThread($conversation, $inbound);
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }
}
