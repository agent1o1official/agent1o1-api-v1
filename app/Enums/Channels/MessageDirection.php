<?php

declare(strict_types=1);

namespace App\Enums\Channels;

/** Which way a channel message went. */
enum MessageDirection: string
{
    case Inbound = 'in';
    case Outbound = 'out';
}
