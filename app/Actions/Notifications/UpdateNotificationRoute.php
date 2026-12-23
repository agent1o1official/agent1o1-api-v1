<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Notifications\NotificationRoute;

/** Change which alerts a rule sends, or where. */
final readonly class UpdateNotificationRoute
{
    /**
     * Save the changes.
     *
     * @param  array{notification_channel_id?: string, event_key?: ?string, category?: ?string, min_severity?: ?string}  $changes
     */
    public function handle(NotificationRoute $route, array $changes): NotificationRoute
    {
        // A rule names an event or a category, and the event wins, so choosing one clears the other.
        if (isset($changes['event_key'])) {
            $changes['category'] = null;
        } elseif (isset($changes['category'])) {
            $changes['event_key'] = null;
        }

        $route->update($changes);

        return $route;
    }
}
