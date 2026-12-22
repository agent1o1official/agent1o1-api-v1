<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Auth\User;
use App\Models\Notifications\NotificationChannel;
use App\Models\Workspaces\Workspace;

/** Stop posting notifications to the channels of the workspaces someone owns. */
final readonly class PauseOwnedNotificationChannels
{
    /** Switch the channels off, keeping their settings so a member can switch them back on. */
    public function handle(User $owner): void
    {
        NotificationChannel::query()
            ->whereIn('workspace_id', Workspace::query()->where('owner_id', $owner->id)->select('id'))
            ->where('is_active', true)
            ->update(['is_active' => false, 'disabled_at' => now()]);
    }
}
