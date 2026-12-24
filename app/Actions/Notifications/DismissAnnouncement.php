<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Auth\User;
use App\Models\Notifications\Announcement;
use App\Models\Notifications\AnnouncementDismissal;

/** Close an announcement for good for one member. */
final readonly class DismissAnnouncement
{
    /** Close it, unless it is one that must stay. */
    public function handle(User $user, Announcement $announcement): void
    {
        if (! (bool) $announcement->getAttribute('dismissible')) {
            return;
        }

        AnnouncementDismissal::query()->firstOrCreate(['announcement_id' => $announcement->id, 'user_id' => $user->id], ['dismissed_at' => now()]);
    }
}
