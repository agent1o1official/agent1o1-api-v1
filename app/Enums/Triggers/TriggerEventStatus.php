<?php

declare(strict_types=1);

namespace App\Enums\Triggers;

/** What became of one event that arrived for a trigger. */
enum TriggerEventStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Fired = 'fired';
    case Ignored = 'ignored';
    case Skipped = 'skipped';
    case Rejected = 'rejected';
    case Failed = 'failed';
    case Held = 'held';
    case Batched = 'batched';

    /** Determine whether it will never leave this status on its own. */
    public function isTerminal(): bool
    {
        return ! in_array($this, [self::Queued, self::Running], true);
    }
}
