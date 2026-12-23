<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Auth\User;
use App\Models\Notifications\NotificationRoute;
use App\Models\Workspaces\Workspace;

/** Add a rule that sends chosen alerts to a channel. */
final readonly class CreateNotificationRoute
{
    /**
     * Add it.
     *
     * @param  array{notification_channel_id: string, event_key?: ?string, category?: ?string, min_severity?: ?string}  $details
     */
    public function handle(Workspace $workspace, User $user, array $details): NotificationRoute
    {
        return NotificationRoute::query()->create([...$details, 'workspace_id' => $workspace->id, 'created_by' => $user->id]);
    }
}
