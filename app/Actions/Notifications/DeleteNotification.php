<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Notifications\InboxNotification;

/** Delete one notification. */
final readonly class DeleteNotification
{
    /** Delete it. */
    public function handle(InboxNotification $notification): void
    {
        $notification->delete();
    }
}
