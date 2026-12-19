<?php

declare(strict_types=1);

namespace App\Console\Commands\Triggers;

use App\Enums\Triggers\TriggerEventStatus;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerEvent;
use App\Services\Triggers\TriggerIntake;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Database\Query\Builder;

/** Run the events triggers held back, once their window is over. */
#[Signature('triggers:flush-batches')]
#[Description('Run held trigger events whose grouping or quiet window is over')]
final class FlushTriggerBatchesCommand extends Command
{
    /** Execute the console command. */
    public function handle(TriggerIntake $intake): int
    {
        $flushed = 0;

        $triggers = Trigger::query()->whereHas('events', fn (Builder $events) => $events->where('status', TriggerEventStatus::Held));

        foreach ($triggers->lazyById(100) as $trigger) {
            if ($intake->heldWindowIsOver($trigger) && $intake->flushHeld($trigger) instanceof TriggerEvent) {
                $flushed++;
            }
        }

        $this->components->info("{$flushed} batches run.");

        return self::SUCCESS;
    }
}
