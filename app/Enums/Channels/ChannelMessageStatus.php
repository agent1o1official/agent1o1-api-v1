<?php

declare(strict_types=1);

namespace App\Enums\Channels;

/** Where a channel message stands: an inbound one received, routed or ignored; an outbound one queued, sent or failed. */
enum ChannelMessageStatus: string
{
    case Received = 'received';
    case Routed = 'routed';
    case Ignored = 'ignored';
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
}
