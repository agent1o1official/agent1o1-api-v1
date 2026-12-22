<?php

declare(strict_types=1);

namespace App\Console\Commands\Triggers;

use App\Enums\Triggers\TriggerEventStatus;
use App\Enums\Triggers\TriggerType;
use App\Jobs\Triggers\FireTriggerEventJob;
use App\Models\Triggers\TriggerEvent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Put trigger events stranded in queued or running back on the queue, so none is lost when a worker dies. */
#[Signature('triggers:retry-stuck')]
#[Description('Re-queue trigger events stranded in queued or running past their grace period')]
final class RetryStuckTriggerEventsCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $queuedBefore = now()->subMinutes(config()->integer('triggers.stuck.queued_after_minutes'));
        $runningBefore = now()->subMinutes(config()->integer('triggers.stuck.running_after_minutes'));
        $retried = 0;

        $stuck = TriggerEvent::query()
            ->with('trigger')
            ->where(fn (Builder $query): Builder => $query
                ->where(fn (Builder $inner): Builder => $inner->where('status', TriggerEventStatus::Queued)->where('created_at', '<', $queuedBefore)->where('updated_at', '<', $queuedBefore))
                ->orWhere(fn (Builder $inner): Builder => $inner->where('status', TriggerEventStatus::Running)->where('updated_at', '<', $runningBefore)))
            ->oldest()
            ->limit(config()->integer('triggers.stuck.batch_size'))
            ->get();

        foreach ($stuck as $event) {
            // A one-time schedule is off as soon as its event is queued, so off doesn't mean unwanted.
            if (! $event->trigger->is_active && ! ($event->source === TriggerType::Schedule && $event->trigger->isOneTimeSchedule() && $event->trigger->disabled_reason === null)) {
                $event->finish(TriggerEventStatus::Skipped, 'Trigger unavailable at retry time.');

                continue;
            }

            $event->requeue();
            // One still queued is unchanged by that, and must not be queued again on the very next run.
            $event->touch();
            dispatch(new FireTriggerEventJob($event));
            $retried++;
        }

        $this->components->info("{$retried} stuck events re-queued.");

        return self::SUCCESS;
    }
}
