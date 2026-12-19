<?php

declare(strict_types=1);

namespace App\Enums\Runtime;

/** Where a sub-agent's task stands. */
enum SubagentTaskStatus: string
{
    case Running = 'running';
    case AwaitingApproval = 'awaiting_approval';
    case Completed = 'completed';
    case Failed = 'failed';

    /** Determine whether it settled. */
    public function isFinished(): bool
    {
        return $this === self::Completed || $this === self::Failed;
    }
}
