<?php

declare(strict_types=1);

namespace App\Console\Commands\Triggers;

use App\Data\Triggers\IncomingEvent;
use App\Enums\Triggers\TriggerType;
use App\Models\Triggers\Trigger;
use App\Services\Triggers\TriggerIntake;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Queue an event for every schedule that is due; the every-minute tick.
 *
 * It starts no runs itself, so the tick costs about the same whether one
 * trigger is due or a thousand.
 */
#[Signature('triggers:run-due')]
#[Description('Queue an event for every due schedule trigger')]
final class RunDueTriggersCommand extends Command
{
    /** Execute the console command. */
    public function handle(TriggerIntake $intake): int
    {
        $now = now();
        $catchUpCutoff = $now->subMinutes(max(0, config()->integer('triggers.schedule_catch_up_minutes')));
        $queued = 0;

        $due = Trigger::query()
            ->where('type', TriggerType::Schedule)
            ->where('is_active', true)
            ->where('next_run_at', '<=', $now)
            ->whereHas('workspace', fn (Builder $workspaces): Builder => $workspaces->whereNull('suspended_at'))
            ->with('workspace');

        foreach ($due->lazyById(100) as $trigger) {
            $slot = $trigger->next_run_at;

            if ($slot === null) {
                continue;
            }

            $trigger->forceFill(['next_run_at' => $trigger->nextRun($now)])->save();

            try {
                if ($this->fireSlot($intake, $trigger, $slot, $catchUpCutoff)) {
                    $queued++;
                }
            } finally {
                if ($trigger->isOneTimeSchedule()) {
                    $trigger->forceFill(['is_active' => false])->save();
                }
            }
        }

        $this->components->info("{$queued} schedule events queued.");

        return self::SUCCESS;
    }

    /** Hand one due slot to intake, unless it was missed by more than the catch-up window; the slot names the delivery, so a second tick can't fire it twice. */
    private function fireSlot(TriggerIntake $intake, Trigger $trigger, CarbonInterface $slot, CarbonInterface $catchUpCutoff): bool
    {
        if ($slot->lt($catchUpCutoff)) {
            Log::info('Schedule trigger slot missed beyond the catch-up window.', ['trigger_id' => $trigger->id, 'slot' => $slot->toIso8601String()]);

            return false;
        }

        try {
            $intake->receive($trigger, new IncomingEvent(TriggerType::Schedule, ['scheduled_at' => $slot->toIso8601String()], 'schedule:'.$slot->format('Y-m-d H:i')));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
