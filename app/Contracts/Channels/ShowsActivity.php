<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\InboundMessage;
use App\Models\Channels\ChannelConversation;

/** A driver whose service can show a message was picked up, with a typing indicator or a reaction, before the reply is ready. */
interface ShowsActivity
{
    /** Show the message was picked up; best effort. */
    public function showPickedUp(ChannelConversation $conversation, InboundMessage $inbound): void;
}
