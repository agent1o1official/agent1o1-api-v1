<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** Which chat with Orb a thread is: the one main thread, or a topic. */
enum ThreadKind: string
{
    case Main = 'main';
    case Topic = 'topic';
}
