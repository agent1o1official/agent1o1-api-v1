<?php

declare(strict_types=1);

namespace App\Enums\Runtime;

/** Where a turn stands: waiting behind another, queued to run, running, paused for decisions, or settled. */
enum TurnStatus: string
{
    case Waiting = 'waiting';
    case Queued = 'queued';
    case Running = 'running';
    case AwaitingApproval = 'awaiting_approval';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    /**
     * Get the statuses of a turn that holds its session.
     *
     * @return list<self>
     */
    public static function inFlight(): array
    {
        return [self::Queued, self::Running];
    }

    /** Determine whether the turn is settled. */
    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::Failed, self::Cancelled], true);
    }
}
