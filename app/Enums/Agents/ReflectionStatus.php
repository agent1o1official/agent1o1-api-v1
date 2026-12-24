<?php

declare(strict_types=1);

namespace App\Enums\Agents;

/** Where a reflection stands: waiting for a decision, applied, dismissed, or replaced by a newer one on the same thing. */
enum ReflectionStatus: string
{
    case Pending = 'pending';
    case Applied = 'applied';
    case Dismissed = 'dismissed';
    case Superseded = 'superseded';
}
