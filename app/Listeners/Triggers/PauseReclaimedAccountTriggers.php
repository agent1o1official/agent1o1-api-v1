<?php

declare(strict_types=1);

namespace App\Listeners\Triggers;

use App\Actions\Triggers\PauseOwnedTriggers;
use App\Events\Auth\AccountReclaimed;

/** Pause the triggers in a reclaimed account's workspaces. */
final readonly class PauseReclaimedAccountTriggers
{
    public function __construct(private PauseOwnedTriggers $pauseOwnedTriggers) {}

    /** Handle the event. */
    public function handle(AccountReclaimed $event): void
    {
        $this->pauseOwnedTriggers->handle($event->user);
    }
}
