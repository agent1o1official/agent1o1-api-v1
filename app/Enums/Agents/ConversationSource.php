<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** How an agent conversation started: a member testing it, a trigger, a customer on a channel, or Orb asking it. */
enum ConversationSource: string
{
    case Test = 'test';
    case Trigger = 'trigger';
    case Channel = 'channel';
    case Orb = 'orb';
}
