<?php

declare(strict_types=1);

namespace App\Services\Runtime\Loop;

use App\Enums\Runtime\TurnStatus;
use App\Models\Runtime\Turn;
use Illuminate\Support\Sleep;

/**
 * Wait a short while for a turn to settle, for callers that want the answer in the same request.
 */
final readonly class TurnWaiter
{
    private const int POLL_MILLISECONDS = 500;

    /**
     * Get the turn once it is over or waits on a decision, or as it stands when the time is up.
     */
    public function settled(Turn $turn, int $seconds): Turn
    {
        $deadline = microtime(true) + $seconds;

        while (! $this->isSettled($turn->refresh()) && microtime(true) < $deadline) {
            Sleep::for(self::POLL_MILLISECONDS)->milliseconds();
        }

        return $turn;
    }

    /**
     * Determine if the turn is over or waits on a decision.
     */
    public function isSettled(Turn $turn): bool
    {
        return $turn->status->isFinished() || $turn->status === TurnStatus::AwaitingApproval;
    }
}
