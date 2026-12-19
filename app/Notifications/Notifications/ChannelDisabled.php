<?php

declare(strict_types=1);

namespace App\Notifications\Notifications;

use App\Enums\Notifications\NotificationType;
use App\Models\Notifications\NotificationChannel;
use App\Notifications\AppNotification;

/** Tell owners and admins a notification channel was switched off after failing again and again. */
final class ChannelDisabled extends AppNotification
{
    public function __construct(NotificationChannel $channel)
    {
        parent::__construct(
            type: NotificationType::ChannelDisabled,
            title: "Notification channel \"{$channel->name}\" was switched off",
            body: "It failed {$channel->consecutive_failures} times in a row. Last error: {$channel->last_error}\nFix it, then switch it back on.",
            data: ['notification_channel_id' => $channel->id],
            workspaceId: $channel->workspace_id,
        );
    }
}
