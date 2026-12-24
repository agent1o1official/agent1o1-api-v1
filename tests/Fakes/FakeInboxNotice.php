<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Enums\Notifications\NotificationType;
use App\Notifications\AppNotification;

/** A notification for a member, as any area would send one. */
final class FakeInboxNotice extends AppNotification
{
    public function __construct(string $workspaceId)
    {
        parent::__construct(type: NotificationType::TriggerDisabled, title: 'A trigger was switched off', body: 'It failed five times.', workspaceId: $workspaceId);
    }
}
