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
use Illuminate\Support\Str;

/** Make a super admin: there is no sign-up, so this or an owner through the API is the only way one comes to exist. */
#[Signature('super-admin:create {email : Email of the new super admin} {--name= : Shown name, the part before the @ when left out} {--role=viewer : owner, operator, finance, support or viewer}')]
#[Description('Create a super admin with a one-time temporary password')]
final class CreateSuperAdminCommand extends Command
{
    use HandlesSuperAdmins;

    /** Execute the console command. */
    public function handle(SuperAdminAccounts $accounts): int
    {
        if (! $this->superAdminEnabled()) {
            return self::FAILURE;
        }

        $role = SuperAdminRole::tryFrom($this->stringOption('role'));
        $email = Str::lower(trim((string) $this->argument('email')));

        if (! $role instanceof SuperAdminRole) {
            $this->components->error('Unknown role. Use: '.implode(', ', array_column(SuperAdminRole::cases(), 'value')).'.');

            return self::FAILURE;
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || SuperAdmin::query()->where('email', $email)->exists()) {
            $this->components->error("{$email} is not a valid email, or a super admin already has it.");

            return self::FAILURE;
        }

        $name = $this->stringOption('name');
        $result = $accounts->create(null, ['name' => $name !== '' ? $name : Str::before($email, '@'), 'email' => $email, 'role' => $role], 'Created from the command line', $this->actorLabel());

        $this->components->info("Created {$role->label()} {$email}.");
        $this->line('Temporary password (shown once): <comment>'.$result['temporary_password'].'</comment>');
        $this->line('They must change it at first sign-in, then set up two-factor authentication.');

        return self::SUCCESS;
    }

    /** Get an option as a string. */
    private function stringOption(string $name): string
    {
        $value = $this->option($name);

        return is_string($value) ? $value : '';
    }
}
