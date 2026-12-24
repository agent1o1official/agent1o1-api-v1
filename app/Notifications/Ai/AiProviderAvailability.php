<?php

declare(strict_types=1);

namespace App\Notifications\Ai;

use App\Enums\Notifications\NotificationType;
use App\Models\Workspaces\Workspace;
use App\Notifications\AppNotification;

/** Tell a workspace that keys for an AI provider were turned off or back on. */
final class AiProviderAvailability extends AppNotification
{
    public function __construct(Workspace $workspace, string $provider, bool $available, ?string $message)
    {
        parent::__construct(
            type: NotificationType::AiProviderAvailabilityChanged,
            title: $available ? "{$provider} keys work again in {$workspace->name}" : "{$provider} keys are paused in {$workspace->name}",
            body: $available ? "Runs can use your {$provider} key again." : ($message ?? "Runs can't use {$provider} keys for now. Other models keep working."),
            data: ['provider' => $provider, 'available' => $available],
            workspaceId: $workspace->id,
        );
    }
}
