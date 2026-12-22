<?php

declare(strict_types=1);

namespace App\Notifications\Triggers;

use App\Enums\Notifications\NotificationType;
use App\Enums\Triggers\TriggerDisabledReason;
use App\Models\Triggers\Trigger;
use App\Notifications\AppNotification;

/** Tell owners, admins and the trigger's creator that the circuit breaker switched it off, and what to do. */
final class TriggerDisabled extends AppNotification
{
    public function __construct(Trigger $trigger, TriggerDisabledReason $reason, ?string $targetName)
    {
        $target = $targetName ?? "a deleted {$trigger->target_type}";

        parent::__construct(
            type: NotificationType::TriggerDisabled,
            title: "A {$trigger->type->value} trigger on \"{$target}\" was switched off",
            body: match ($reason) {
                TriggerDisabledReason::Failures => "It failed {$trigger->consecutive_failure_count} times in a row, so it was switched off to stop the failures. Check its recent events, fix the cause (often an expired account or a changed URL), then switch it back on.",
                TriggerDisabledReason::Storm => "More than {$trigger->stormLimit()} events arrived in a minute, so it was switched off before it filled the workspace with runs. Look for a loop or a bulk import at the source, then switch it back on. A trigger that expects bursts can group them with \"Group events\" or \"Wait for quiet\", or raise its storm limit.",
                TriggerDisabledReason::Skips => "Its last {$trigger->consecutive_skip_count} events were dropped without running (out of credits, or the previous run was still going), so it was switched off. Top up credits or make it fire less often, then switch it back on.",
                TriggerDisabledReason::Trashed => 'Its Playbook is in the trash. Restore the Playbook to switch it back on.',
                TriggerDisabledReason::AccountReclaimed => 'The account that owns this workspace was claimed by its email owner. Check what this trigger does, then switch it back on.',
            },
            data: ['trigger_id' => $trigger->id, 'target_type' => $trigger->target_type, 'target_id' => $trigger->target_id, 'reason' => $reason->value],
            workspaceId: $trigger->workspace_id,
        );
    }
}
