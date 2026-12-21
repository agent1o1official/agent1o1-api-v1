<?php

declare(strict_types=1);

namespace App\Listeners\Orb;

use App\Actions\Orb\RewindTaskCheckpoint;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnFinished;
use App\Models\Runs\Run;

/** When a task's turn fails or is cancelled, give back the checkpoints its run advanced, so the next brief doesn't skip what it never read. */
final readonly class RewindTaskCheckpointAfterFailure
{
    /**
     * Create a new listener instance.
     */
    public function __construct(private RewindTaskCheckpoint $rewind) {}

    /**
     * Handle the event.
     */
    public function handle(TurnFinished $event): void
    {
        $turn = $event->turn;

        if ($turn->run_id === null || ! in_array($turn->status, [TurnStatus::Failed, TurnStatus::Cancelled], true)) {
            return;
        }

        $run = Run::query()->find($turn->run_id);

        if ($run instanceof Run) {
            $this->rewind->handle($run);
        }
    }
}
