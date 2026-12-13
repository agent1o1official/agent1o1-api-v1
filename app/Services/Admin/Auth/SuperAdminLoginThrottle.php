<?php

declare(strict_types=1);

namespace App\Services\Admin\Auth;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Services\Integrations\Nodes\Cast;

/**
 * Lock one account after repeated failed sign-ins, from however many addresses.
 *
 * The count only resets on a successful sign-in, and each multiple of the
 * attempt limit locks for longer, along the configured backoff.
 */
final readonly class SuperAdminLoginThrottle
{
    /**
     * Refuse a locked account.
     *
     * @throws AdminRefused
     */
    public function assertNotLocked(SuperAdmin $admin): void
    {
        if ($admin->isLocked()) {
            throw new AdminRefused('This account is temporarily locked. Try again later.', 429, ['retry_after' => max(1, ($admin->locked_until?->getTimestamp() ?? 0) - now()->getTimestamp())]);
        }
    }

    /** Count a failure, getting the lock in seconds when it locked the account. */
    public function recordFailure(?SuperAdmin $admin): ?int
    {
        if (! $admin instanceof SuperAdmin) {
            return null;
        }

        $maxAttempts = max(1, config()->integer('super_admin_auth.lockout.max_attempts'));
        $admin->increment('failed_login_count');

        if ($admin->failed_login_count % $maxAttempts !== 0) {
            return null;
        }

        $backoff = array_values(array_map(Cast::int(...), config()->array('super_admin_auth.lockout.backoff')));
        $tier = intdiv($admin->failed_login_count, $maxAttempts) - 1;
        $minutes = $backoff[min($tier, count($backoff) - 1)] ?? 15;
        $admin->forceFill(['locked_until' => now()->addMinutes($minutes)])->save();

        return $minutes * 60;
    }

    /** Clear the count after a successful sign-in. */
    public function clear(SuperAdmin $admin): void
    {
        if ($admin->failed_login_count !== 0 || $admin->locked_until !== null) {
            $admin->forceFill(['failed_login_count' => 0, 'locked_until' => null])->save();
        }
    }
}
