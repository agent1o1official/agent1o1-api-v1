<?php

declare(strict_types=1);

namespace App\Listeners\Notifications;

use App\Actions\Notifications\PauseOwnedNotificationChannels;
use App\Events\Auth\AccountReclaimed;

/** Stop posting to the notification channels of a reclaimed account's workspaces. */
final readonly class PauseReclaimedAccountChannels
{
    public function __construct(private PauseOwnedNotificationChannels $pauseOwnedNotificationChannels) {}

    /** Handle the event. */
    public function handle(AccountReclaimed $event): void
    {
        $this->pauseOwnedNotificationChannels->handle($event->user);
    }
}
