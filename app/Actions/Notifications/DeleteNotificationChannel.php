<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Notifications\NotificationChannel;
use App\Models\Workspaces\Workspace;

/** Delete a notification channel, with its rules and history. */
final readonly class DeleteNotificationChannel
{
    public function __construct(private RecordAuditEvent $audit) {}

    /** Delete it. */
    public function handle(Workspace $workspace, NotificationChannel $channel): void
    {
        $channel->delete();

        $this->audit->handle($workspace, AuditAction::NotificationChannelDeleted, $channel, ['type' => $channel->type->value, 'name' => $channel->name]);
    }
}
