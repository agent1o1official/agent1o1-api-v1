<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/** How much thought a model puts into an answer; more is slower and costs more. */
enum ModelEffort: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
}
