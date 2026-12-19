<?php

declare(strict_types=1);

namespace App\Listeners\Admin;

use App\Events\Billing\CancellationHelpRequested;
use App\Services\Admin\Alerts\SecurityAlerter;

/** Tell the operators when a subscriber asks for help instead of cancelling, so someone reaches out while they are still a customer. */
final readonly class AlertOnCancellationHelpRequested
{
    /**
     * Create a new listener instance.
     */
    public function __construct(private SecurityAlerter $alerter) {}

    /** Handle the event. */
    public function handle(CancellationHelpRequested $event): void
    {
        $this->alerter->raise('cancellation_help_requested', "{$event->workspace->name} asked for help instead of cancelling", [
            'workspace_id' => $event->workspace->id,
            'workspace' => $event->workspace->name,
            'requested_by' => $event->requestedBy->email,
            'plan' => $event->plan,
            'comment' => $event->comment,
        ]);
    }
}
