<?php

declare(strict_types=1);

namespace App\Services\Admin\Auth;

use App\Exceptions\Admin\AdminRefused;
use App\Models\Admin\SuperAdmin;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;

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

        // The row is locked so parallel failures count in turn and none steps over the lockout.
        $lockedFor = DB::transaction(function () use ($admin): ?int {
            $current = SuperAdmin::query()->whereKey($admin->id)->lockForUpdate()->firstOrFail();

            return $this->count($current);
        });

        $admin->refresh();

        return $lockedFor;
    }

    /** Add a failure to the count, and lock the account every time it reaches the limit again. */
    private function count(SuperAdmin $admin): ?int
    {
        $maxAttempts = max(1, config()->integer('super_admin_auth.lockout.max_attempts'));
        $failures = $admin->failed_login_count + 1;
        $admin->forceFill(['failed_login_count' => $failures])->save();

        if ($failures % $maxAttempts !== 0) {
            return null;
        }

        $backoff = array_values(array_map(Cast::int(...), config()->array('super_admin_auth.lockout.backoff')));
        $tier = intdiv($failures, $maxAttempts) - 1;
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
