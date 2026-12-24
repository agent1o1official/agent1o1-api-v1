<?php

declare(strict_types=1);

namespace App\Services\Admin\Customers;

use App\Actions\Auth\RevokeTokens;
use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Models\Auth\User;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Support\Facades\DB;

/** What a super admin can do to a user: suspend and restore them, sign them out everywhere, and resend the verification email; each audited with its reason. */
final readonly class UserModeration
{
    public function __construct(private AdminAudit $audit, private RevokeTokens $revokeTokens) {}

    /** Suspend a user and end their sessions. */
    public function suspend(SuperAdmin $actor, User $user, string $reason): User
    {
        if ($user->isSuspended()) {
            return $user;
        }

        DB::transaction(function () use ($actor, $user, $reason): void {
            $user->forceFill(['suspended_at' => now(), 'suspended_reason' => $reason])->save();
            $this->audit->record($actor, 'users.suspended', $user, ['suspended' => false], ['suspended' => true], $reason);
        });
        $this->revokeTokens->handle($user);

        return $user;
    }

    /** Restore a suspended user. */
    public function unsuspend(SuperAdmin $actor, User $user, string $reason): User
    {
        if (! $user->isSuspended()) {
            return $user;
        }

        DB::transaction(function () use ($actor, $user, $reason): void {
            $user->forceFill(['suspended_at' => null, 'suspended_reason' => null])->save();
            $this->audit->record($actor, 'users.unsuspended', $user, ['suspended' => true], ['suspended' => false], $reason);
        });

        return $user;
    }

    /** End every session of a user. */
    public function forceLogout(SuperAdmin $actor, User $user, string $reason): void
    {
        $this->revokeTokens->handle($user);
        $this->audit->record($actor, 'users.force_logout', $user, reason: $reason);
    }

    /**
     * Send the verification email again; refused once the address is verified, so it can't be used to mail an inbox for nothing.
     *
     * @throws AdminRefused
     */
    public function resendVerification(SuperAdmin $actor, User $user, string $reason): void
    {
        if ($user->hasVerifiedEmail()) {
            throw new AdminRefused('This user has already verified their email.', 409);
        }

        $user->sendEmailVerificationNotification();
        $this->audit->record($actor, 'users.verification_resent', $user, reason: $reason);
    }
}
