<?php

declare(strict_types=1);

namespace App\Listeners\Runs;

use App\Enums\Runs\NodeRunStatus;
use App\Events\Runs\NodeRunFinished;
use App\Jobs\Runs\ChargeNodeRunJob;
use App\Models\Runs\Run;
use App\Services\Ai\Usage\CreditMeter;
use Throwable;

/**
 * Add a finished step's credits to the totals of its run and the runs around it, for the per-run cap, and queue its charge.
 *
 * Only steps that ran are charged, completed or failed, priced by their type and the usage they returned.
 * A pricing failure is reported, never breaking the run.
 */
final readonly class ChargeFinishedStep
{
    public function __construct(
        private CreditMeter $meter,
    ) {}

    /** Handle the event. */
    public function handle(NodeRunFinished $event): void
    {
        if (! in_array($event->nodeRun->status, [NodeRunStatus::Completed, NodeRunStatus::Failed], true)) {
            return;
        }

        try {
            $credits = $this->meter->nodeRun($event->nodeRun->type, $event->nodeRun->usage);

            if ($credits > 0) {
                Run::query()->whereKey(Run::lineageOf($event->nodeRun->run_id))->increment('credits_accrued', $credits);
            }

            dispatch(new ChargeNodeRunJob($event->nodeRun->id))->afterCommit();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
