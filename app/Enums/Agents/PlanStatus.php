<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** Where an approved plan stands: being carried out, all steps taken, or replaced by a newer one. */
enum PlanStatus: string
{
    case Active = 'active';
    case Done = 'done';
    case Replaced = 'replaced';
}
