<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\HandlesSuperAdmins;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Accounts\SuperAdminAccounts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** End every session of one super admin. */
#[Signature('super-admin:revoke-tokens {email : Email of the super admin}')]
#[Description('End every session of a super admin')]
final class RevokeSuperAdminTokensCommand extends Command
{
    use HandlesSuperAdmins;

    /** Execute the console command. */
    public function handle(SuperAdminAccounts $accounts): int
    {
        return $this->changeAccount((string) $this->argument('email'), fn (SuperAdmin $admin): SuperAdmin => $accounts->revokeSessions(null, $admin, 'Run from the command line', $this->actorLabel()), 'All sessions ended.');
    }
}
