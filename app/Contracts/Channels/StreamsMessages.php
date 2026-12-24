<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Models\Channels\ChannelConversation;

/** A driver whose service shows a reply as it is written with its own streaming, instead of a message changed every few seconds. */
interface StreamsMessages
{
    /** Start a streamed reply with its first words and get its id; null when replies can't be streamed there. */
    public function startStream(ChannelConversation $conversation, string $text): ?string;

    /** Add words to a streamed reply. */
    public function appendStream(ChannelConversation $conversation, string $streamId, string $text): void;

    /** End a streamed reply, adding its last words. */
    public function stopStream(ChannelConversation $conversation, string $streamId, string $text = ''): void;
}
