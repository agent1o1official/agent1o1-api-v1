<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Data\Notifications\NotificationGrouping;
use App\Events\Notifications\InboxChanged;
use App\Models\Auth\User;
use App\Models\Notifications\InboxNotification;
use App\Notifications\AppNotification;

/**
 * Put a notification in someone's inbox, and tell their open apps.
 *
 * A repeat of a grouped event inside its window bumps the count on the unread one instead of adding another.
 */
final class InboxChannel
{
    /** Store the notification, or fold it into its group. */
    public function send(object $notifiable, AppNotification $notification): void
    {
        if (! $notifiable instanceof User) {
            return;
        }

        // A retry of a send that already stored its row must not fail on the same id.
        if ($notification->id !== null && InboxNotification::query()->whereKey($notification->id)->exists()) {
            return;
        }

        $groupKey = $notification->groupKey();
        $grouping = $notification->type->definition()->grouping;

        $existing = $groupKey === null || ! $grouping instanceof NotificationGrouping ? null : InboxNotification::query()
            ->where('notifiable_type', $notifiable->getMorphClass())
            ->where('notifiable_id', $notifiable->getKey())
            ->where('group_key', $groupKey)
            ->whereNull('read_at')
            ->whereNull('archived_at')
            ->where('occurred_at', '>=', now()->subMinutes($grouping->windowMinutes))
            ->latest('occurred_at')
            ->first();

        if ($existing !== null) {
            $existing->increment('group_count', 1, ['occurred_at' => now(), 'data' => $notification->toInbox($notifiable)]);

            event(new InboxChanged($notifiable->id, $existing->id));

            return;
        }

        $row = InboxNotification::query()->forceCreate([
            'id' => $notification->id,
            'type' => $notification::class,
            'notifiable_type' => $notifiable->getMorphClass(),
            'notifiable_id' => $notifiable->getKey(),
            'workspace_id' => $notification->workspaceId,
            'event_key' => $notification->type->value,
            'category' => $notification->type->definition()->category,
            'severity' => $notification->severity(),
            'group_key' => $groupKey,
            'data' => $notification->toInbox($notifiable),
            'occurred_at' => now(),
        ]);

        event(new InboxChanged($notifiable->id, $row->id));
    }
}
