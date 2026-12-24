<?php

declare(strict_types=1);

namespace App\Services\Triggers;

use App\Actions\Notifications\SendNotification;
use App\Contracts\Triggers\ForgivesMissedRuns;
use App\Enums\Triggers\TriggerDisabledReason;
use App\Models\Triggers\Trigger;
use App\Notifications\Triggers\TriggerDisabled;

/** Count a trigger's failed and dropped events in a row, and switch it off when there are too many. */
final readonly class TriggerBreaker
{
    public function __construct(
        private TriggerTargets $targets,
        private SendNotification $sendNotification,
    ) {}

    /** Count one more event in a row that failed to start a run. */
    public function recordFailure(Trigger $trigger): void
    {
        $trigger->increment('consecutive_failure_count');

        if ($trigger->consecutive_failure_count >= $trigger->maxFailures()) {
            $this->switchOff($trigger, TriggerDisabledReason::Failures);
        }
    }

    /** Count one more event in a row dropped without running, which is not the trigger's fault but still means it fires more than the workspace can run; a target that forgives missed runs keeps its schedule. */
    public function recordSkip(Trigger $trigger): void
    {
        if ($this->targets->find($trigger->target_type) instanceof ForgivesMissedRuns) {
            return;
        }

        $trigger->increment('consecutive_skip_count');

        if ($trigger->consecutive_skip_count >= config()->integer('triggers.skips_before_disable')) {
            $this->switchOff($trigger, TriggerDisabledReason::Skips);
        }
    }

    /** Switch it off for taking in far more events in a minute than it can sensibly run. */
    public function recordStorm(Trigger $trigger): void
    {
        $this->switchOff($trigger, TriggerDisabledReason::Storm);
    }

    /** Clear both streaks after an event started a run. */
    public function recordSuccess(Trigger $trigger): void
    {
        $trigger->forceFill(['consecutive_failure_count' => 0, 'consecutive_skip_count' => 0, 'last_run_at' => now()])->save();
    }

    /** Switch it off once and tell its owners, admins and creator why. */
    private function switchOff(Trigger $trigger, TriggerDisabledReason $reason): void
    {
        if (! $trigger->is_active) {
            return;
        }

        $trigger->forceFill(['is_active' => false, 'disabled_reason' => $reason])->save();

        $this->sendNotification->handle(
            [...$trigger->workspace->ownersAndAdmins(), $trigger->creator],
            new TriggerDisabled($trigger, $reason, $this->targets->name($trigger)),
        );
    }
}
