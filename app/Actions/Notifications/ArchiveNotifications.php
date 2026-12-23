<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Data\Notifications\NotificationSelection;
use App\Models\Auth\User;

/** Move someone's chosen notifications out of the inbox. */
final readonly class ArchiveNotifications
{
    /** Archive them, marking them read, and get how many changed. */
    public function handle(User $user, NotificationSelection $selection): int
    {
        return $user->notifications()->reorder()->chosen($selection)->whereNull('archived_at')
            ->toBase()->update(['archived_at' => now(), 'read_at' => now(), 'updated_at' => now()]);
    }
}
