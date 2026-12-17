<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Alerts\AlertDelivery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Send a test alert to every place set to receive alerts, to check delivery without waiting for a real problem. */
#[Signature('super-admin:alert-test {severity=warning : info, warning or critical}')]
#[Description('Send a test alert to every place set to receive alerts')]
final class TestAlertCommand extends Command
{
    /** Execute the console command. */
    public function handle(AlertDelivery $delivery): int
    {
        $severity = (string) $this->argument('severity');

        if (! in_array($severity, ['info', 'warning', 'critical'], true)) {
            $this->components->error('The severity must be info, warning or critical.');

            return self::FAILURE;
        }

        $places = array_keys(array_filter([
            'mail' => config()->array('super_admin_alerts.recipients.mail', []) !== [],
            'Discord' => filled(config('super_admin_alerts.recipients.discord')),
            'webhook' => filled(config('super_admin_alerts.recipients.webhook')),
        ]));

        if (! $delivery->send('alert_test', 'Test alert: nothing is wrong', ['note' => 'Sent by super-admin:alert-test to check delivery.', 'environment' => config()->string('app.env')], $severity)) {
            $this->components->error('The alert reached nowhere. Set SUPER_ADMIN_ALERT_EMAILS, ADMIN_ALERT_DISCORD_WEBHOOK or ADMIN_ALERT_WEBHOOK_URL, and check the log for errors.');

            return self::FAILURE;
        }

        $this->components->info('Test alert sent to: '.implode(', ', $places).'.');

        return self::SUCCESS;
    }
}
