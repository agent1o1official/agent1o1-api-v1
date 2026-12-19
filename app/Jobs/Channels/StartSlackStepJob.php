<?php

declare(strict_types=1);

namespace App\Jobs\Channels;

use App\Models\Channels\SlackWorkflowStep;
use App\Services\Channels\SlackSteps;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Start a Slack custom step off the webhook's request. */
#[Timeout(55)]
#[Tries(1)]
final class StartSlackStepJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $stepId)
    {
        $lane = config('queue.lanes.channels');
        $this->onQueue(is_string($lane) ? $lane : null);
    }

    /** Start it. */
    public function handle(SlackSteps $steps): void
    {
        $step = SlackWorkflowStep::query()->with('account')->find($this->stepId);

        if ($step instanceof SlackWorkflowStep) {
            $steps->start($step);
        }
    }
}
