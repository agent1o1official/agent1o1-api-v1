<?php

declare(strict_types=1);

namespace App\Enums\Triggers;

/** Why the circuit breaker switched a trigger off. */
enum TriggerDisabledReason: string
{
    case Failures = 'failures';
    case Skips = 'skips';
    case Storm = 'storm';
}
