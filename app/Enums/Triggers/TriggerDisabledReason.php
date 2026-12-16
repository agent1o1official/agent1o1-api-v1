<?php

declare(strict_types=1);

namespace App\Enums\Triggers;

/** Why a trigger was switched off without a member asking: the circuit breaker did it, or its workflow went to the trash. */
enum TriggerDisabledReason: string
{
    case Failures = 'failures';
    case Skips = 'skips';
    case Storm = 'storm';
    case Trashed = 'trashed';
}
