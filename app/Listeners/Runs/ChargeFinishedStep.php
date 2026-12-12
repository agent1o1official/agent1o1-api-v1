<?php

declare(strict_types=1);

namespace App\Listeners\Runs;

use App\Events\Runs\NodeRunFinished;
use App\Jobs\Runs\ChargeNodeRunJob;
use App\Models\Runs\Run;
use App\Services\Ai\Usage\CreditMeter;
use Throwable;

/**
 * Add a finished step's credits to its run's total, for the per-run cap, and queue its charge.
 *
 * The step is priced by its type and the usage it returned. A pricing failure is reported, never breaking the run.
 */
final readonly class ChargeFinishedStep
{
    public function __construct(
        private CreditMeter $meter,
    ) {}

    /** Handle the event. */
    public function handle(NodeRunFinished $event): void
    {
        try {
            $credits = $this->meter->nodeRun($event->nodeRun->type, $event->nodeRun->usage);

            if ($credits > 0) {
                Run::query()->whereKey($event->nodeRun->run_id)->increment('credits_accrued', $credits);
            }

            dispatch(new ChargeNodeRunJob($event->nodeRun->id))->afterCommit();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
