<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\Notifications\NotificationType;
use App\Models\Auth\User;
use Illuminate\Support\Facades\URL;

/** Build the links notifications carry: into the frontend, and to unsubscribe in one click. */
final class NotificationLinks
{
    /** Make a frontend path absolute; a full URL is left as it is. */
    public static function absolute(?string $path): ?string
    {
        if ($path === null || preg_match('#^https?://#', $path) === 1) {
            return $path;
        }

        return rtrim(config()->string('app.frontend_url'), '/').'/'.ltrim($path, '/');
    }

    /** Get the settings page for a workspace's notifications, or the account's. */
    public static function settings(?string $workspaceId): ?string
    {
        return self::absolute($workspaceId === null ? '/settings/notifications' : '/'.rawurlencode($workspaceId).'/settings/notifications');
    }

    /** Get a signed link that switches one event's email off, for the List-Unsubscribe header. */
    public static function oneClickUnsubscribe(User $user, NotificationType $event, ?string $workspaceId): string
    {
        return URL::signedRoute('internal.notifications.unsubscribe', array_filter([
            'user' => $user->id,
            'event' => $event->value,
            'workspace' => $workspaceId,
        ]));
    }
}
