<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Contracts\Auth\PersonalDataSource;
use App\Models\Auth\User;
use App\Models\Notifications\AccountNotificationPreference;
use App\Models\Notifications\InboxNotification;
use App\Models\Notifications\NotificationPreference;

/** A person's inbox and notification settings. */
final class NotificationPersonalData implements PersonalDataSource
{
    /** Get it. */
    public function personalData(User $user): array
    {
        return [
            'notifications/inbox' => $user->notifications()->get()->map(fn (InboxNotification $notification): array => $notification->only(['event_key', 'data', 'read_at', 'occurred_at']))->all(),
            'notifications/settings' => [
                'account' => AccountNotificationPreference::query()->where('user_id', $user->id)->get()->map(fn (AccountNotificationPreference $row): array => $row->only(['key', 'in_app', 'email', 'email_digest']))->all(),
                'workspaces' => NotificationPreference::query()->where('user_id', $user->id)->get()->map(fn (NotificationPreference $row): array => $row->only(['workspace_id', 'key', 'in_app', 'email', 'email_digest']))->all(),
            ],
        ];
    }
}
