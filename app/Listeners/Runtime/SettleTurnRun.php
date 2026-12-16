<?php

declare(strict_types=1);

namespace App\Listeners\Runtime;

use App\Actions\Runtime\SettleTurnRun as SettleRun;
use App\Events\Runtime\TurnFinished;

/** Settle the run a turn was started for once the turn is over. */
final readonly class SettleTurnRun
{
    /** Create a new listener instance. */
    public function __construct(private SettleRun $settle) {}

    /** Handle the event. */
    public function handle(TurnFinished $event): void
    {
        $this->settle->handle($event->turn);
    }
}
