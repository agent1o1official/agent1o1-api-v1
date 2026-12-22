<?php

declare(strict_types=1);

namespace App\Jobs\Runtime;

use App\Enums\Runtime\TurnStatus;
use App\Models\Runtime\Turn;
use App\Services\Runtime\Loop\TurnRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/** Run one runtime turn on the long-running queue; never retried, since its tools may already have acted. */
#[Timeout(880)]
#[Tries(1)]
final class RunTurnJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $turnId)
    {
        $lane = config('queue.lanes.ai');
        $this->onQueue(is_string($lane) ? $lane : null);
        $this->onConnection(config()->string('queue.long_running_connection'));
        $this->afterCommit();
    }

    /** Run the turn. */
    public function handle(TurnRunner $runner): void
    {
        $turn = Turn::query()->find($this->turnId);

        if ($turn instanceof Turn) {
            $runner->run($turn);
        }
    }

    /** Fail a turn whose worker gave up on it. */
    public function failed(?Throwable $exception): void
    {
        $turn = Turn::query()->find($this->turnId);

        // A turn paused for approval or waiting its turn has no worker to lose.
        if ($turn instanceof Turn && in_array($turn->status, TurnStatus::inFlight(), true)) {
            resolve(TurnRunner::class)->failLost($turn);
        }
    }
}
