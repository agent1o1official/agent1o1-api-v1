<?php

declare(strict_types=1);

namespace App\Listeners\Admin;

use App\Events\Billing\CreditUsageCrossed;
use App\Services\Admin\Alerts\SecurityAlerter;

/** Tell the operators when a workspace has used most of its credits, so they can reach out before it stops. */
final readonly class AlertOnHighCreditUsage
{
    /**
     * Create a new listener instance.
     */
    public function __construct(private SecurityAlerter $alerter) {}

    /** Handle the event; below the configured share nothing is sent. */
    public function handle(CreditUsageCrossed $event): void
    {
        $threshold = config()->integer('super_admin_alerts.usage_threshold_percent');

        if ($threshold <= 0 || $event->percent < $threshold) {
            return;
        }

        $this->alerter->raise('workspace_usage_high', "{$event->workspace->name} has used {$event->percent}% of its credits", ['workspace_id' => $event->workspace->id, 'percent' => $event->percent]);
    }
}
