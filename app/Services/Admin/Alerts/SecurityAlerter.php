<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts;

use App\Notifications\Admin\SecurityAlert;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Raise a super admin security alert: always logged, and mailed to the configured recipients when the event is on; a failing alert never fails the request that raised it. */
final readonly class SecurityAlerter
{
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
        $recipients = config()->array('super_admin_alerts.recipients.mail', []);

        if ($recipients === []) {
            return;
        }

        try {
            Notification::route('mail', $recipients)->notify(new SecurityAlert($event, $summary, $context));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
