<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Data\Notifications\ChannelDetails;
use App\Enums\Workspaces\AuditAction;
use App\Models\Auth\User;
use App\Models\Notifications\NotificationChannel;
use App\Models\Workspaces\Workspace;

/** Add a channel the workspace's alerts can be sent to. */
final readonly class CreateNotificationChannel
{
    public function __construct(private RecordAuditEvent $audit) {}

    /** Add it. */
    public function handle(Workspace $workspace, User $user, ChannelDetails $details): NotificationChannel
    {
        $channel = NotificationChannel::query()->create([
            ...$details->attributes(),
            'workspace_id' => $workspace->id,
            'created_by' => $user->id,
        ]);

        $this->audit->handle($workspace, AuditAction::NotificationChannelCreated, $channel, ['type' => $channel->type->value, 'name' => $channel->name]);

        return $channel;
    }
}
