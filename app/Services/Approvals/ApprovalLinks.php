<?php

declare(strict_types=1);

namespace App\Services\Approvals;

use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/**
 * Make the signed links that let a person approve or reject from an email, without signing in.
 */
final class ApprovalLinks
{
    private const int DAYS = 7;

    /**
     * Get the person's signed link to decide it, or null when it needs answers only the app can take or isn't theirs to decide.
     */
    public static function decide(Approval $approval, User $user): ?string
    {
        if ($approval->form !== null || ! $approval->isOpen() || ! $approval->canBeDecidedBy($user)) {
            return null;
        }

        $latest = CarbonImmutable::now()->addDays(self::DAYS);
        $expires = $approval->expires_at !== null && $approval->expires_at->lessThan($latest) ? $approval->expires_at : $latest;

        return URL::temporarySignedRoute('internal.approvals.email-decision.show', $expires, ['approval' => $approval->id, 'user' => $user->id]);
    }
}
