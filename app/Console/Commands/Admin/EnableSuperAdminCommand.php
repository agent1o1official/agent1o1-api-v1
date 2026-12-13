<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\HandlesSuperAdmins;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Accounts\SuperAdminAccounts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Switch a super admin back on. */
#[Signature('super-admin:enable {email : Email of the super admin}')]
#[Description('Enable a disabled super admin')]
final class EnableSuperAdminCommand extends Command
{
    use HandlesSuperAdmins;

    /** Execute the console command. */
    public function handle(SuperAdminAccounts $accounts): int
    {
        return $this->changeAccount((string) $this->argument('email'), fn (SuperAdmin $admin): SuperAdmin => $accounts->enable(null, $admin, 'Run from the command line', $this->actorLabel()), 'Account enabled.');
    }
}
