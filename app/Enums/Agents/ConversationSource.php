<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** How an agent conversation started: a member testing it, a trigger, a customer on a channel, Orb asking it, an eval case, a workflow step, or the public API. */
enum ConversationSource: string
{
    case Test = 'test';
    case Trigger = 'trigger';
    case Channel = 'channel';
    case Orb = 'orb';
    case Eval = 'eval';
    case Workflow = 'workflow';
    case Api = 'api';
}
