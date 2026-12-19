<?php

declare(strict_types=1);

namespace App\Enums\Channels;

/** Whether a connected account takes and sends messages. */
enum ChannelAccountStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
}
