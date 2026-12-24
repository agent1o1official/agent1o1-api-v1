<?php

declare(strict_types=1);

namespace App\Listeners\Workflows;

use App\Events\Runs\RunCancelled;
use App\Events\Runs\RunCompleted;
use App\Events\Runs\RunFailed;
use App\Services\Workflows\SlackStepResults;

/** Tell Slack how a run a Workflow Builder step started ended. */
final readonly class CompleteSlackWorkflowSteps
{
    public function __construct(private SlackStepResults $results) {}

    /** Handle the event. */
    public function handle(RunCompleted|RunFailed|RunCancelled $event): void
    {
        $this->results->settle($event->run);
    }
}
