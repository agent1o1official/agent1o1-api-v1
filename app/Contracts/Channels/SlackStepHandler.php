<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Exceptions\Channels\SlackStepRefused;
use App\Models\Channels\SlackWorkflowStep;
use App\Models\Runs\Run;

/** What runs one kind of Slack Workflow Builder custom step; areas register theirs with SlackSteps. */
interface SlackStepHandler
{
    /** Get the step's callback id in the app manifest. */
    public function callbackId(): string;

    /**
     * Start the step's work, linking its run to the step; Slack hears the outcome when the run ends.
     *
     * @throws SlackStepRefused
     */
    public function start(SlackWorkflowStep $step): void;

    /**
     * Get what the step hands Slack once its run finished.
     *
     * @return array<string, string>
     */
    public function outputs(SlackWorkflowStep $step, Run $run): array;
}
