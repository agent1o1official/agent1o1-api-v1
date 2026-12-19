<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Data\Notifications\ResolvedPreference;
use App\Enums\Notifications\NotificationScope;
use App\Enums\Notifications\NotificationType;
use App\Models\Auth\User;
use App\Models\Notifications\AccountNotificationPreference;
use App\Models\Notifications\NotificationPreference;

/**
 * Work out where someone gets a notification.
 *
 * A setting for the event wins over one for its category, which wins over
 * the event's defaults; a mandatory event always uses its defaults.
 */
final class PreferenceResolver
{
    /** Resolve the person's choice for the event, in the workspace for a workspace event. */
    public function resolve(User $user, NotificationType $event, ?string $workspaceId): ResolvedPreference
    {
        $definition = $event->definition();
        $defaults = new ResolvedPreference($definition->defaultInApp, $definition->defaultEmail);

        if ($definition->mandatory) {
            return $defaults;
        }

        $keys = [$event->value, $definition->category->preferenceKey()];
        $rows = $definition->scope === NotificationScope::Workspace && $workspaceId !== null
            ? NotificationPreference::query()->where('workspace_id', $workspaceId)->where('user_id', $user->id)->whereIn('key', $keys)->get()
            : AccountNotificationPreference::query()->where('user_id', $user->id)->whereIn('key', $keys)->get();

        $row = $rows->firstWhere('key', $event->value) ?? $rows->firstWhere('key', $definition->category->preferenceKey());

        return $row === null ? $defaults : new ResolvedPreference($row->in_app, $row->email, $row->email_digest);
    }
}
