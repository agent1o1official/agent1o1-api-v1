<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Auth\User;
use App\Models\Notifications\AccountNotificationPreference;
use App\Models\Notifications\NotificationPreference;
use App\Models\Workspaces\Workspace;

/** Save where someone gets notifications, for the account or one workspace. */
final readonly class UpdateNotificationPreferences
{
    /**
     * Save each change; a field left out keeps its current value.
     *
     * @param  list<array{key: string, in_app?: bool, email?: bool, email_digest?: bool}>  $changes
     */
    public function handle(User $user, ?Workspace $workspace, array $changes): void
    {
        foreach ($changes as $change) {
            $values = array_intersect_key($change, ['in_app' => true, 'email' => true, 'email_digest' => true]);

            $workspace instanceof Workspace
                ? NotificationPreference::query()->updateOrCreate(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'key' => $change['key']], $values)
                : AccountNotificationPreference::query()->updateOrCreate(['user_id' => $user->id, 'key' => $change['key']], $values);
        }
    }
}
