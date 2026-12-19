<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** Who wrote an Orb message. */
enum MessageRole: string
{
    case User = 'user';
    case Orb = 'orb';
}
