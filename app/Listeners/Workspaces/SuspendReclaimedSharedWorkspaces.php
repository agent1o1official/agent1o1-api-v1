<?php

declare(strict_types=1);

namespace App\Listeners\Workspaces;

use App\Actions\Workspaces\SuspendSharedWorkspaces;
use App\Events\Auth\AccountReclaimed;

/** Lock the shared workspaces of a reclaimed account. */
final readonly class SuspendReclaimedSharedWorkspaces
{
    public function __construct(private SuspendSharedWorkspaces $suspendSharedWorkspaces) {}

    /** Handle the event. */
    public function handle(AccountReclaimed $event): void
    {
        $this->suspendSharedWorkspaces->handle($event->user);
    }
}
