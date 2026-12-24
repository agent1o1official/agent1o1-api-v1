<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\PersonalDataSource;
use App\Models\Auth\AuthEventLog;
use App\Models\Auth\SocialAccount;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;

/** A person's account: their profile, how they sign in, their security log and their workspaces. */
final class AccountPersonalData implements PersonalDataSource
{
    /** Get it. */
    public function personalData(User $user): array
    {
        return [
            'profile' => $user->only(['id', 'name', 'email', 'email_verified_at', 'job_role', 'discovery_source', 'timezone', 'onboarding_completed_at', 'marketing_opted_out_at', 'created_at', 'updated_at']) + ['two_factor_enabled' => $user->hasTwoFactorEnabled()],
            'security/sign_in_methods' => $user->socialAccounts()->get()->map(fn (SocialAccount $account): array => $account->only(['provider', 'created_at']))->all(),
            'security/activity' => $user->authEvents()->oldest()->get()->map(fn (AuthEventLog $event): array => $event->only(['event', 'ip_address', 'user_agent', 'created_at']))->all(),
            'workspaces' => $user->workspaces()->get()->map(fn (Workspace $workspace): array => [...$workspace->only(['id', 'name', 'slug']), 'role' => $workspace->roleOf($user)?->value])->all(),
        ];
    }
}
