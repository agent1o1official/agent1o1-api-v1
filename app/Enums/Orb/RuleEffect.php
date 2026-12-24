<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** What a member's rule does to an action it covers: let it run, always ask, or never do it. */
enum RuleEffect: string
{
    case Allow = 'allow';
    case Ask = 'ask';
    case Deny = 'deny';
}
