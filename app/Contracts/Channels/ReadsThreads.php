<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\InboundMessage;
use App\Data\Channels\ThreadMessage;
use App\Models\Channels\ChannelConversation;

/** A driver whose service lets the app read a thread, so someone brought in midway knows what was said before. */
interface ReadsThreads
{
    /**
     * Get what was said in the message's thread before it, oldest first; none when the message starts the thread.
     *
     * @return list<ThreadMessage>
     */
    public function earlierInThread(ChannelConversation $conversation, InboundMessage $inbound): array;
}
