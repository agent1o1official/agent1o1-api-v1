<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts;

use Illuminate\Support\Facades\Log;

/** Raise a super admin security alert: when its event is on, logged and sent to everyone set to receive alerts; a failing alert never fails the request that raised it. */
final readonly class SecurityAlerter
{
    /** Create a new service instance. */
    public function __construct(private AlertDelivery $delivery) {}

    /**
     * Raise one.
     *
     * @param  array<string, mixed>  $context
     */
    public function raise(string $event, string $summary, array $context = []): void
    {
        if (! config()->boolean('super_admin_alerts.enabled') || ! config()->boolean("super_admin_alerts.events.{$event}", false)) {
            return;
        }

        Log::warning("Super Admin alert: {$summary}", ['event' => $event] + $context);
        $this->delivery->send($event, $summary, $context);
    }
}
