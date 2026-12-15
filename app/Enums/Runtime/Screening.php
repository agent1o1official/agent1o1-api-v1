<?php

declare(strict_types=1);

namespace App\Enums\Runtime;

/** What a host's screening says about a call: run it without asking, ask the person, only pretend to run it, not now, or never. */
enum Screening: string
{
    case Allow = 'allow';
    case Ask = 'ask';
    case Simulate = 'simulate';
    case Hold = 'hold';
    case Refuse = 'refuse';
}
