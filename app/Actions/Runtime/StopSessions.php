<?php

declare(strict_types=1);

namespace App\Actions\Runtime;

use App\Enums\Runtime\TurnStatus;
use App\Exceptions\Runtime\TurnNotCancellable;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Loop\TurnLoop;

/** Stop the running or waiting turns of some sessions, as when someone texts "!stop". */
final readonly class StopSessions
{
    /**
     * Create a new action instance.
     */
    public function __construct(private TurnLoop $loop) {}

    /**
     * Stop them, and get how many turns were stopped.
     *
     * @param  list<string>  $sessionIds
     */
    public function handle(array $sessionIds): int
    {
        $stopped = 0;

        foreach (Turn::query()->whereIn('session_id', $sessionIds)->whereIn('status', [TurnStatus::Running, TurnStatus::Queued, TurnStatus::AwaitingApproval])->whereNull('cancel_requested_at')->get() as $turn) {
            try {
                $this->loop->cancel($turn);
                $stopped++;
            } catch (TurnNotCancellable) {
                continue;
            }
        }

        return $stopped;
    }
}
