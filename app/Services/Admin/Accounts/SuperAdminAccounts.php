<?php

declare(strict_types=1);

namespace App\Services\Admin\Accounts;

use App\Enums\Admin\SuperAdminRole;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Alerts\SecurityAlerter;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Auth\SuperAdminTokens;
use App\Services\Admin\Auth\SuperAdminTwoFactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Manage super admin accounts and roles, from the accounts API or the command line; the rules live here so neither can break them.
 *
 * At least one active owner always exists, and nobody changes their own role,
 * disables themselves or resets their own two-factor: another owner, or the
 * command line, must.
 */
final readonly class SuperAdminAccounts
{
    public function __construct(
        private AdminAudit $audit,
        private SuperAdminTokens $tokens,
        private SuperAdminTwoFactor $twoFactor,
        private SecurityAlerter $alerter,
    ) {}

    /**
     * Make an account with a one-time password, which counts as expired, so the first sign-in sets a new one and then two-factor.
     *
     * @param  array{name: string, email: string, role: SuperAdminRole, allowed_ips?: array<int, string>|null}  $data
     *
     * @return array{admin: SuperAdmin, temporary_password: string}
     */
    public function create(?SuperAdmin $actor, array $data, ?string $reason = null, ?string $actorLabel = null): array
    {
        $temporaryPassword = Str::password(24);

        $admin = DB::transaction(function () use ($actor, $data, $temporaryPassword, $reason, $actorLabel): SuperAdmin {
            $admin = new SuperAdmin([
                'name' => $data['name'],
                'email' => Str::lower(trim($data['email'])),
                'password' => $temporaryPassword,
                'allowed_ips' => $data['allowed_ips'] ?? null,
            ]);

            $admin->forceFill([
                'role' => $data['role'],
                'created_by' => $actor?->id,
                'password_changed_at' => null,
            ])->save();

            $this->audit->record($actor, 'accounts.created', $admin, null, [
                'email' => $admin->email,
                'role' => $admin->role->value,
            ], $reason, $actorLabel);

            return $admin;
        });

        $this->alerter->raise('account_created', 'A super admin account was created.', [
            'email' => $admin->email,
            'role' => $admin->role->value,
            'by' => $actor->email ?? $actorLabel,
        ]);

        return ['admin' => $admin, 'temporary_password' => $temporaryPassword];
    }

    /**
     * Rename an account or change its allowed addresses.
     *
     * @param  array{name?: string, allowed_ips?: array<int, string>|null}  $data
     */
    public function update(?SuperAdmin $actor, SuperAdmin $target, array $data, ?string $actorLabel = null): SuperAdmin
    {
        $original = $target->getAttributes();

        $target->fill($data)->save();

        $this->audit->recordChanges($actor, 'accounts.updated', $target, $original, actorLabel: $actorLabel);

        return $target;
    }

    /**
     * Change an account's role; losing power ends the sessions issued under the old one.
     *
     * @throws AdminRefused
     */
    public function changeRole(?SuperAdmin $actor, SuperAdmin $target, SuperAdminRole $role, ?string $reason = null, ?string $actorLabel = null): SuperAdmin
    {
        $this->assertNotSelf($actor, $target, 'change your own role');

        $previous = $target->role;

        if ($previous === $role) {
            return $target;
        }

        if ($previous === SuperAdminRole::Owner) {
            $this->assertAnotherActiveOwner($target);
        }

        DB::transaction(function () use ($actor, $target, $role, $previous, $reason, $actorLabel): void {
            $target->forceFill(['role' => $role])->save();

            $this->audit->record(
                $actor,
                'accounts.role_changed',
                $target,
                ['role' => $previous->value],
                ['role' => $role->value],
                $reason,
                $actorLabel,
            );
        });

        // Losing power ends the sessions that were issued under the old role:
        // all of them when leaving owner, the ability to refresh otherwise.
        if ($previous === SuperAdminRole::Owner) {
            $this->tokens->revokeAllFor($target);
        } elseif (count($role->abilities()) < count($previous->abilities())) {
            $this->tokens->revokeRefreshTokensFor($target);
        }

        $this->alerter->raise('role_changed', 'A super admin role was changed.', [
            'email' => $target->email,
            'from' => $previous->value,
            'to' => $role->value,
            'by' => $actor->email ?? $actorLabel,
        ]);

        return $target;
    }

    /**
     * Switch an account off and end its sessions.
     *
     * @throws AdminRefused
     */
    public function disable(?SuperAdmin $actor, SuperAdmin $target, ?string $reason = null, ?string $actorLabel = null): SuperAdmin
    {
        $this->assertNotSelf($actor, $target, 'disable your own account');

        if ($target->isDisabled()) {
            return $target;
        }

        if ($target->isOwner()) {
            $this->assertAnotherActiveOwner($target);
        }

        DB::transaction(function () use ($actor, $target, $reason, $actorLabel): void {
            $target->forceFill(['disabled_at' => now()])->save();

            $this->audit->record($actor, 'accounts.disabled', $target, ['disabled' => false], ['disabled' => true], $reason, $actorLabel);
        });

        $this->tokens->revokeAllFor($target);

        $this->alerter->raise('account_disabled', 'A super admin account was disabled.', [
            'email' => $target->email,
            'by' => $actor->email ?? $actorLabel,
        ]);

        return $target;
    }

    /** Switch an account back on, clearing its lockout. */
    public function enable(?SuperAdmin $actor, SuperAdmin $target, ?string $reason = null, ?string $actorLabel = null): SuperAdmin
    {
        if (! $target->isDisabled()) {
            return $target;
        }

        DB::transaction(function () use ($actor, $target, $reason, $actorLabel): void {
            $target->forceFill([
                'disabled_at' => null,
                'failed_login_count' => 0,
                'locked_until' => null,
            ])->save();

            $this->audit->record($actor, 'accounts.enabled', $target, ['disabled' => true], ['disabled' => false], $reason, $actorLabel);
        });

        return $target;
    }

    /**
     * Reset an account's two-factor, for a lost device, and end its sessions.
     *
     * @throws AdminRefused
     */
    public function resetTwoFactor(?SuperAdmin $actor, SuperAdmin $target, ?string $reason = null, ?string $actorLabel = null): SuperAdmin
    {
        $this->assertNotSelf($actor, $target, 'reset your own two-factor authentication');

        DB::transaction(function () use ($actor, $target, $reason, $actorLabel): void {
            $this->twoFactor->reset($target);

            $this->audit->record($actor, 'accounts.two_factor_reset', $target, ['two_factor' => true], ['two_factor' => false], $reason, $actorLabel);
        });

        $this->tokens->revokeAllFor($target);

        $this->alerter->raise('two_factor_reset', 'A super admin had two-factor authentication reset.', [
            'email' => $target->email,
            'by' => $actor->email ?? $actorLabel,
        ]);

        return $target;
    }

    /** End every session of an account. */
    public function revokeSessions(?SuperAdmin $actor, SuperAdmin $target, ?string $reason = null, ?string $actorLabel = null): SuperAdmin
    {
        $this->tokens->revokeAllFor($target);

        $this->audit->record($actor, 'accounts.sessions_revoked', $target, reason: $reason, actorLabel: $actorLabel);

        return $target;
    }

    /**
     * Refuse a change to one's own account.
     *
     * @throws AdminRefused
     */
    private function assertNotSelf(?SuperAdmin $actor, SuperAdmin $target, string $action): void
    {
        if ($actor instanceof SuperAdmin && $actor->is($target)) {
            throw new AdminRefused("You cannot {$action}. Ask another owner.", 409);
        }
    }

    /**
     * Refuse to leave no active owner.
     *
     * @throws AdminRefused
     */
    private function assertAnotherActiveOwner(SuperAdmin $target): void
    {
        $anotherOwnerExists = SuperAdmin::query()
            ->where('role', SuperAdminRole::Owner->value)
            ->whereNull('disabled_at')
            ->whereKeyNot($target->getKey())
            ->exists();

        if (! $anotherOwnerExists) {
            throw new AdminRefused('At least one active owner must remain.', 409);
        }
    }
}
