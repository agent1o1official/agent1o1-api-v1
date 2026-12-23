<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Workspaces\AuditAction;
use App\Models\Notifications\NotificationChannel;
use App\Models\Workspaces\Workspace;

/** Replace a notification channel's signing secret; the old one stops at once. */
final readonly class RotateNotificationChannelSecret
{
    public function __construct(private RecordAuditEvent $audit) {}

    /** Replace it. */
    public function handle(Workspace $workspace, NotificationChannel $channel): NotificationChannel
    {
        $channel->forceFill(['signing_secret' => NotificationChannel::newSigningSecret()])->save();

        $this->audit->handle($workspace, AuditAction::NotificationChannelSecretRotated, $channel, ['type' => $channel->type->value, 'name' => $channel->name]);

        return $channel;
    }
}
