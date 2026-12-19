<?php

declare(strict_types=1);

namespace App\Services\Workflows;

use App\Enums\Channels\SlackStepStatus;
use App\Enums\Runs\RunStatus;
use App\Models\Channels\SlackWorkflowStep;
use App\Models\Runs\Run;
use App\Services\Channels\SlackSteps;
use Throwable;

/** Tell Slack how a run a Workflow Builder step started ended: its status, output and a link, or its error. */
final readonly class SlackStepResults
{
    public function __construct(private SlackSteps $steps) {}

    /** Report a finished run to the steps waiting on it; a run still going is left for later. */
    public function settle(Run $run): void
    {
        if (! in_array($run->status, [RunStatus::Completed, RunStatus::Failed, RunStatus::Cancelled], true)) {
            return;
        }

        foreach (SlackWorkflowStep::query()->with('account')->where('run_id', $run->id)->where('status', SlackStepStatus::Running)->get() as $step) {
            try {
                if ($run->status === RunStatus::Completed) {
                    $this->steps->complete($step, $this->steps->outputsFor($step, $run));
                } else {
                    $this->steps->fail($step, $run->status === RunStatus::Cancelled ? 'The run was cancelled.' : 'The run failed: '.($run->error ?? 'unknown error'));
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
