<?php

declare(strict_types=1);

namespace App\Listeners\Workflows;

use App\Actions\Notifications\SendNotification;
use App\Events\Runs\RunFailed as RunFailedEvent;
use App\Models\Workflows\Workflow;
use App\Notifications\Runs\RunFailed;
use App\Services\Workflows\Diagnostics\NodeTester;

/** Tell owners, admins and whoever started it that a workflow run failed; a run inside another is reported by the outer one, and a step test shows its own error. */
final readonly class NotifyWorkflowRunFailed
{
    public function __construct(private SendNotification $sendNotification) {}

    /** Handle the event. */
    public function handle(RunFailedEvent $event): void
    {
        $run = $event->run;

        if ($run->workflow_id === null || $run->parent_run_id !== null || $run->trigger_type === NodeTester::TRIGGER_TYPE) {
            return;
        }

        $name = Workflow::withTrashed()->whereKey($run->workflow_id)->value('name');

        $this->sendNotification->handle(
            [...$run->workspace->ownersAndAdmins(), $run->triggeredBy],
            new RunFailed($run, is_string($name) ? "\"{$name}\" failed" : 'A workflow run failed', $run->workflow_id, $run->error),
        );
    }
}
