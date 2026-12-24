<?php

declare(strict_types=1);

namespace App\Enums\Runs;

/** Where one step of a run stands. */
enum NodeRunStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case AwaitingApproval = 'awaiting_approval';
    case AwaitingCallback = 'awaiting_callback';
    case Paused = 'paused';
    case Completed = 'completed';
    case Failed = 'failed';
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';

    /**
     * Get the statuses of steps still going.
     *
     * @return list<self>
     */
    public static function inFlight(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status): bool => ! $status->isTerminal()));
    }

    /** Determine whether the step is over. */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Failed, self::Skipped, self::Cancelled], true);
    }
}
