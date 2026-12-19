<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\HandlesSuperAdmins;
use App\Services\Admin\Alerts\SecurityAlerter;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Auth\SuperAdminTokens;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** The emergency button: end every super admin session, so a stolen token stops working; to shut the panel itself, set SUPER_ADMIN_ENABLED=false. */
#[Signature('super-admin:lockdown {--reason= : Why, kept in the audit log}')]
#[Description('End every super admin session at once, for a suspected compromise')]
final class LockdownSuperAdminsCommand extends Command
{
    use HandlesSuperAdmins;

    /** Execute the console command. */
    public function handle(SuperAdminTokens $tokens, AdminAudit $audit, SecurityAlerter $alerter): int
    {
        if (! $this->superAdminEnabled()) {
            return self::FAILURE;
        }

        $ended = $tokens->revokeEverything();
        $reason = $this->option('reason');
        $reason = is_string($reason) && $reason !== '' ? $reason : 'Lockdown from the command line';
        $audit->record(null, 'accounts.lockdown', after: ['sessions_ended' => $ended], reason: $reason, actorLabel: $this->actorLabel());
        $alerter->raise('lockdown', "Every Super Admin session was ended: {$reason}", ['by' => $this->actorLabel(), 'sessions_ended' => $ended]);
        $this->components->info("Ended {$ended} session(s). Every super admin has to sign in again.");

        return self::SUCCESS;
    }
}
