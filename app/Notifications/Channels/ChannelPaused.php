<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Enums\Channels\ChannelKind;
use App\Enums\Notifications\NotificationType;
use App\Notifications\AppNotification;

/** Tell owners and admins a channel they use is paused across the platform. */
final class ChannelPaused extends AppNotification
{
    public function __construct(ChannelKind $kind, ?string $message, string $workspaceId)
    {
        parent::__construct(
            type: NotificationType::ChannelPaused,
            title: "{$kind->label()} is paused for now",
            body: trim(($message ?? '').' Messages on it may not get through until it is back. We\'ll tell you when it is; you don\'t need to do anything.'),
            data: ['kind' => $kind->value],
            workspaceId: $workspaceId,
        );
    }
}
