<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** Where a watched email thread stands: still waiting, someone replied, the member was reminded, or they stopped it. */
enum ReplyWatchStatus: string
{
    case Waiting = 'waiting';
    case Replied = 'replied';
    case Reminded = 'reminded';
    case Stopped = 'stopped';
}
