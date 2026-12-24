<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** Which chat with Orb a thread is: the one main thread, a topic, or a task's own chat. */
enum ThreadKind: string
{
    case Main = 'main';
    case Topic = 'topic';
    case Task = 'task';
    case Private = 'private';
}
