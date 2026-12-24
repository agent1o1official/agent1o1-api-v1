<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Data\Notifications\NotificationSelection;
use App\Models\Auth\User;

/** Delete someone's chosen notifications for good. */
final readonly class DeleteNotifications
{
    /** Delete them, and get how many went; choosing all of them empties the archive and never touches the inbox. */
    public function handle(User $user, NotificationSelection $selection): int
    {
        $query = $user->notifications()->reorder()->chosen($selection);

        if ($selection->all) {
            $query->whereNotNull('archived_at');
        }

        return $query->toBase()->delete();
    }
}
