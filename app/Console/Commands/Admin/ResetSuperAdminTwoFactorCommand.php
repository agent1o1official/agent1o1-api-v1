<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\HandlesSuperAdmins;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Accounts\SuperAdminAccounts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Reset a super admin's two-factor sign-in, for a lost device. */
#[Signature('super-admin:reset-2fa {email : Email of the super admin}')]
#[Description('Reset a super admin two-factor sign-in (lost device) and end their sessions')]
final class ResetSuperAdminTwoFactorCommand extends Command
{
    use HandlesSuperAdmins;

    /** Execute the console command. */
    public function handle(SuperAdminAccounts $accounts): int
    {
        return $this->changeAccount((string) $this->argument('email'), fn (SuperAdmin $admin): SuperAdmin => $accounts->resetTwoFactor(null, $admin, 'Run from the command line', $this->actorLabel()), 'Two-factor authentication reset. They set it up again at next sign-in.');
    }
}
