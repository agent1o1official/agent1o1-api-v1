<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Enums\Channels\ChannelKind;
use App\Enums\Notifications\NotificationType;
use App\Notifications\AppNotification;

/** Tell someone who asked that a channel is now open. */
final class ChannelOpened extends AppNotification
{
    public function __construct(ChannelKind $kind, string $workspaceId)
    {
        parent::__construct(
            type: NotificationType::ChannelAvailable,
            title: "{$kind->label()} is now available",
            body: "You asked to hear when {$kind->label()} opened. You can connect it now.",
            data: ['kind' => $kind->value],
            workspaceId: $workspaceId,
        );
    }
}
