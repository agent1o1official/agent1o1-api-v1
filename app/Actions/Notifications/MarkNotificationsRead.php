<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Data\Notifications\NotificationSelection;
use App\Models\Auth\User;

/** Mark someone's chosen notifications read. */
final readonly class MarkNotificationsRead
{
    /** Mark them read, and get how many changed. */
    public function handle(User $user, NotificationSelection $selection): int
    {
        return $user->notifications()->reorder()->chosen($selection)->whereNull('read_at')
            ->toBase()->update(['read_at' => now(), 'updated_at' => now()]);
    }
}
