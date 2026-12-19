<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/** What a recorded forecast predicts: monthly recurring revenue, or the platform's daily AI spend, both in cents. */
enum ForecastKind: string
{
    case Revenue = 'revenue';
    case Spend = 'spend';
}
