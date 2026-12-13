<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\InboundMessage;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelMessage;

/**
 * Something channel messages are routed to, such as Orb or an agent; it registers itself with ChannelDestinations.
 *
 * It answers through ChannelOutbox, from its own work.
 */
interface ChannelDestination
{
    /** Get the key accounts and conversations name it by. */
    public function key(): string;

    /** Take a message routed to it. */
    public function receive(ChannelConversation $conversation, ChannelMessage $message, InboundMessage $inbound): void;
}
