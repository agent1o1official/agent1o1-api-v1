<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\HandlesSuperAdmins;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Accounts\SuperAdminAccounts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Switch a super admin off. */
#[Signature('super-admin:disable {email : Email of the super admin}')]
#[Description('Disable a super admin and end their sessions')]
final class DisableSuperAdminCommand extends Command
{
    use HandlesSuperAdmins;

    /** Execute the console command. */
    public function handle(SuperAdminAccounts $accounts): int
    {
        return $this->changeAccount((string) $this->argument('email'), fn (SuperAdmin $admin): SuperAdmin => $accounts->disable(null, $admin, 'Run from the command line', $this->actorLabel()), 'Account disabled and all sessions ended.');
    }
}
