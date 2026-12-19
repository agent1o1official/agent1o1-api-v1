<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Enums\Channels\ChannelKind;
use App\Enums\Notifications\NotificationType;
use App\Notifications\AppNotification;

/** Tell owners and admins a paused channel they use is back. */
final class ChannelResumed extends AppNotification
{
    public function __construct(ChannelKind $kind, string $workspaceId)
    {
        parent::__construct(
            type: NotificationType::ChannelResumed,
            title: "{$kind->label()} is back",
            body: 'Messages go through again. Look at recent conversations for any that were missed.',
            data: ['kind' => $kind->value],
            workspaceId: $workspaceId,
        );
    }
}
