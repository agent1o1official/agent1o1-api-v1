<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin\Concerns;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use Closure;
use Illuminate\Support\Str;

/** What the super-admin commands share: they refuse to run while the panel is off, and the account rules apply on the command line too. */
trait HandlesSuperAdmins
{
    /** Determine whether the panel is on, saying so when it isn't. */
    protected function superAdminEnabled(): bool
    {
        if (config()->boolean('super_admin.enabled')) {
            return true;
        }

        $this->components->error('Super Admin is disabled. Set SUPER_ADMIN_ENABLED=true to use this command.');

        return false;
    }

    /** Get who the audit log names for a change made here. */
    protected function actorLabel(): string
    {
        return 'cli:'.get_current_user();
    }

    /**
     * Run a change on the account with an email, turning a refused rule into an error message.
     *
     * @param  Closure(SuperAdmin): mixed  $change
     */
    protected function changeAccount(string $email, Closure $change, string $done): int
    {
        if (! $this->superAdminEnabled()) {
            return self::FAILURE;
        }

        $admin = SuperAdmin::query()->where('email', Str::lower(trim($email)))->first();

        if (! $admin instanceof SuperAdmin) {
            $this->components->error("No super admin with the email {$email}.");

            return self::FAILURE;
        }

        try {
            $change($admin);
        } catch (AdminRefused $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info($done);

        return self::SUCCESS;
    }
}
