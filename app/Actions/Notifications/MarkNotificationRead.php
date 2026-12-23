<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Notifications\InboxNotification;

/** Mark one notification read. */
final readonly class MarkNotificationRead
{
    /** Mark it. */
    public function handle(InboxNotification $notification): InboxNotification
    {
        $notification->markAsRead();

        return $notification;
    }
}
