<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Models\Channels\ChannelConversation;

/** A destination that can leave a conversation behind and begin a new one when someone texts "/new". */
interface StartsAfresh
{
    /** End what was being talked about, so the next message begins anew; false when a person has the conversation, which stays open. */
    public function startAfresh(ChannelConversation $conversation): bool;
}
