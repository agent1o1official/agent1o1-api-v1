<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** How a task came about: the member asked, Orb suggested it, it repeats on a schedule, or an agent handed it over. */
enum TaskOrigin: string
{
    case Ask = 'ask';
    case Suggestion = 'suggestion';
    case Schedule = 'schedule';
    case Handoff = 'handoff';
}
