<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/** How quickly a model answers, as the model picker describes it. */
enum ModelSpeed: string
{
    case Fast = 'fast';
    case Balanced = 'balanced';
    case Thorough = 'thorough';
}
