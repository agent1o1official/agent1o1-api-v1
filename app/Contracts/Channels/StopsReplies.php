<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Models\Channels\ChannelConversation;

/** A destination that can stop the reply it is working on when someone texts "!stop". */
interface StopsReplies
{
    /** Stop whatever is answering the conversation; false when nothing was. */
    public function stop(ChannelConversation $conversation): bool;
}
