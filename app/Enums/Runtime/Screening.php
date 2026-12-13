<?php

declare(strict_types=1);

namespace App\Enums\Runtime;

/** What a host's screening says about a call: run it without asking, ask the person, or never run it. */
enum Screening: string
{
    case Allow = 'allow';
    case Ask = 'ask';
    case Refuse = 'refuse';
}
