<?php

declare(strict_types=1);

namespace App\Actions\Triggers;

use App\Enums\Triggers\TriggerDisabledReason;
use App\Enums\Triggers\TriggerType;
use App\Models\Auth\User;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;

/** Switch off everything that starts by itself in the workspaces someone owns. */
final readonly class PauseOwnedTriggers
{
    /** Pause the webhook, schedule and polling triggers; a member can switch each back on. */
    public function handle(User $owner): void
    {
        // Saved one by one, so push subscriptions are cancelled too.
        Trigger::query()
            ->with('workspace')
            ->whereIn('workspace_id', Workspace::query()->where('owner_id', $owner->id)->select('id'))
            ->where('is_active', true)
            ->where('type', '!=', TriggerType::Manual)
            ->lazyById(100)
            ->each(fn (Trigger $trigger): bool => $trigger->forceFill(['is_active' => false, 'disabled_reason' => TriggerDisabledReason::AccountReclaimed])->save());
    }
}
