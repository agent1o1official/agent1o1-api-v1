<?php

declare(strict_types=1);

namespace App\Jobs\Runs;

use App\Actions\Billing\DeductCredits;
use App\Models\Runs\NodeRun;
use App\Services\Ai\Usage\CreditMeter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/** Charge the workspace for one finished step; charging the same step again does nothing. */
#[Backoff([10, 60, 300])]
#[Tries(3)]
final class ChargeNodeRunJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $nodeRunId,
    ) {}

    /** Execute the job. */
    public function handle(DeductCredits $deductCredits, CreditMeter $meter): void
    {
        $nodeRun = NodeRun::query()->with('run.workspace')->find($this->nodeRunId);

        if ($nodeRun === null || $nodeRun->finished_at === null) {
            return;
        }

        $deductCredits->handle($nodeRun->run->workspace, $meter->nodeRun($nodeRun->type, $nodeRun->usage), $nodeRun, "Node '{$nodeRun->key}' ({$nodeRun->type})");
    }
}
