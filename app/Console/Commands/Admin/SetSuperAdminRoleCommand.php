<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Console\Commands\Admin\Concerns\HandlesSuperAdmins;
use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Accounts\SuperAdminAccounts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Change a super admin's role in an emergency. */
#[Signature('super-admin:set-role {email : Email of the super admin} {role : owner, operator, finance, support or viewer}')]
#[Description('Change a super admin role from the command line (audited; one active owner must remain)')]
final class SetSuperAdminRoleCommand extends Command
{
    use HandlesSuperAdmins;

    /** Execute the console command. */
    public function handle(SuperAdminAccounts $accounts): int
    {
        $role = SuperAdminRole::tryFrom((string) $this->argument('role'));

        if (! $role instanceof SuperAdminRole) {
            $this->components->error('Unknown role. Use: '.implode(', ', array_column(SuperAdminRole::cases(), 'value')).'.');

            return self::FAILURE;
        }

        return $this->changeAccount((string) $this->argument('email'), fn (SuperAdmin $admin): SuperAdmin => $accounts->changeRole(null, $admin, $role, 'Run from the command line', $this->actorLabel()), "Role set to {$role->label()}.");
    }
}
