<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\Billing\SubscriptionStatus;
use App\Models\Auth\User;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Models\Workspaces\WorkspaceMember;

/**
 * What stops an account being deleted: a workspace it owns that other people still use, or one that will be charged again.
 *
 * Deleting an account deletes the workspaces it owns, so those have to be
 * handed over, emptied or cancelled first. A subscription already cancelled
 * and only running out its paid time doesn't block.
 */
final readonly class AccountDeletion
{
    public const string REASON_HAS_OTHER_MEMBERS = 'has_other_members';

    public const string REASON_ACTIVE_SUBSCRIPTION = 'active_subscription';

    /**
     * Get the owned workspaces that block deleting, and why.
     *
     * @return list<array{id: string, name: string, reasons: list<string>}>
     */
    public function blockers(User $user): array
    {
        $blockers = [];

        foreach (Workspace::query()->where('owner_id', $user->id)->get() as $workspace) {
            $reasons = [];

            if (WorkspaceMember::query()->where('workspace_id', $workspace->id)->where('user_id', '!=', $user->id)->exists()) {
                $reasons[] = self::REASON_HAS_OTHER_MEMBERS;
            }

            if (Subscription::query()->where('workspace_id', $workspace->id)->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::Trialing, SubscriptionStatus::PastDue])->whereNull('ends_at')->exists()) {
                $reasons[] = self::REASON_ACTIVE_SUBSCRIPTION;
            }

            if ($reasons !== []) {
                $blockers[] = ['id' => $workspace->id, 'name' => $workspace->name, 'reasons' => $reasons];
            }
        }

        return $blockers;
    }

    /** Determine whether deleting asks for the password: an account made through Google or GitHub never chose one. */
    public function requiresPassword(User $user): bool
    {
        return ! $user->socialAccounts()->exists();
    }
}
