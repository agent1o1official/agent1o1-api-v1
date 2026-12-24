<?php

declare(strict_types=1);

namespace App\Exceptions\Triggers;

use RuntimeException;

/** Thrown when a trigger's target kind is not registered or its target is gone. */
final class TriggerTargetMissing extends RuntimeException
{
    public function __construct(string $triggerId)
    {
        parent::__construct("Trigger {$triggerId} has no runnable target.");
    }
}
