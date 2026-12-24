<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\Auth\User;
use App\Models\Notifications\NotificationDigestItem;
use App\Notifications\AppNotification;
use Illuminate\Support\Str;

/** Hold an email back for the person's daily summary instead of sending it now. */
final class DigestChannel
{
    /** Store the notification for the next summary. */
    public function send(object $notifiable, AppNotification $notification): void
    {
        if (! $notifiable instanceof User) {
            return;
        }

        NotificationDigestItem::query()->create([
            'user_id' => $notifiable->id,
            'workspace_id' => $notification->workspaceId,
            'event_key' => $notification->type->value,
            'title' => Str::limit($notification->title, 490),
            'body' => $notification->body,
            'action_url' => $notification->actionUrl(),
        ]);
    }
}
