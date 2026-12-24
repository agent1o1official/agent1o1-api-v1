<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Data\Notifications\NotificationSelection;
use App\Models\Auth\User;

/** Bring someone's chosen notifications back to the inbox. */
final readonly class UnarchiveNotifications
{
    /** Unarchive them, and get how many changed. */
    public function handle(User $user, NotificationSelection $selection): int
    {
        return $user->notifications()->reorder()->chosen($selection)->whereNotNull('archived_at')
            ->toBase()->update(['archived_at' => null, 'updated_at' => now()]);
    }
}
