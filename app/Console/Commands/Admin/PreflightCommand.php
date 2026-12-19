<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Audit\AuditChainVerifier;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Check that the super admin panel is safe to run in production: owners with two-factor, alert recipients, dashboard networks, backups, HTTPS and an intact audit log. */
#[Signature('super-admin:preflight')]
#[Description('Check the super admin panel is ready for production')]
final class PreflightCommand extends Command
{
    /** Execute the console command. */
    public function handle(AuditChainVerifier $chain): int
    {
        $owners = SuperAdmin::query()->where('role', SuperAdminRole::Owner)->whereNull('disabled_at');
        $withoutTwoFactor = SuperAdmin::query()->whereNull('disabled_at')->whereNull('two_factor_confirmed_at')->count();

        $checks = [
            ['The panel is switched on', config()->boolean('super_admin.enabled'), 'Set SUPER_ADMIN_ENABLED=true.'],
            ['The app key is set', config('app.key') !== null && config('app.key') !== '', 'Run php artisan key:generate.'],
            ['Debug mode is off', ! config()->boolean('app.debug'), 'Set APP_DEBUG=false.'],
            ['The app is served over HTTPS', str_starts_with(config()->string('app.url'), 'https://'), 'Set APP_URL to an https:// address.'],
            ['At least one owner exists', (clone $owners)->exists(), 'Run php artisan super-admin:create with --role=owner.'],
            ['There is more than one owner', (clone $owners)->count() > 1, 'Add a second owner so one lost device can\'t lock everyone out.'],
            ['Every account has two-factor on', $withoutTwoFactor === 0, "{$withoutTwoFactor} active accounts have no confirmed authenticator."],
            ['Alert emails are set', config()->array('super_admin_alerts.recipients.mail', []) !== [], 'Set SUPER_ADMIN_ALERT_EMAILS.'],
            ['Dashboard networks are set', config()->array('super_admin_security.dashboard_ips', []) !== [], 'Set the dashboard IPs so Horizon and Pulse can be reached.'],
            ['Backups are on', config()->boolean('backups.enabled'), 'Set BACKUPS_ENABLED=true and a backup disk.'],
            ['Backups leave this server', config()->string('backups.disk') !== 'local', 'Point BACKUP_DISK at off-site storage.'],
            ['The audit log is intact', $this->chainIntact($chain), 'Run php artisan super-admin:audit-verify to see where it breaks.'],
        ];

        $failed = 0;

        foreach ($checks as [$label, $passed, $fix]) {
            if ($passed) {
                $this->components->twoColumnDetail($label, '<fg=green>ok</>');

                continue;
            }

            $failed++;
            $this->components->twoColumnDetail($label, "<fg=red>{$fix}</>");
        }

        if ($failed > 0) {
            $this->components->error("{$failed} checks failed.");

            return self::FAILURE;
        }

        $this->components->info('The super admin panel is ready.');

        return self::SUCCESS;
    }

    /** Determine whether the audit chain verifies, treating a database error as broken. */
    private function chainIntact(AuditChainVerifier $chain): bool
    {
        try {
            return $chain->verify()['intact'];
        } catch (Throwable) {
            return false;
        }
    }
}
