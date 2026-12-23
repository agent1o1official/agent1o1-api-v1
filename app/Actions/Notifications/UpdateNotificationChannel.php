<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Data\Notifications\ChannelDetails;
use App\Enums\Workspaces\AuditAction;
use App\Models\Notifications\NotificationChannel;
use App\Models\Workspaces\Workspace;

/** Rename a notification channel, re-point it, or switch it on or off. */
final readonly class UpdateNotificationChannel
{
    public function __construct(private RecordAuditEvent $audit) {}

    /** Save what is given; switching it back on clears its failures. */
    public function handle(Workspace $workspace, NotificationChannel $channel, ChannelDetails $details): NotificationChannel
    {
        $channel->fill($details->attributes());

        if ($details->isActive === true && $channel->isDirty('is_active')) {
            $channel->forceFill(['consecutive_failures' => 0, 'disabled_at' => null]);
        }

        $changed = array_keys($channel->getDirty());
        $channel->save();

        if ($changed !== []) {
            $this->audit->handle($workspace, AuditAction::NotificationChannelUpdated, $channel, ['type' => $channel->type->value, 'name' => $channel->name, 'changed' => array_values(array_diff($changed, ['config', 'signing_secret', 'updated_at']))]);
        }

        return $channel;
    }
}
