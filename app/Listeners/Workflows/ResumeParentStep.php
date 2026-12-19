<?php

declare(strict_types=1);

namespace App\Listeners\Workflows;

use App\Events\Runs\RunCompleted;
use App\Events\Runs\RunFailed;
use App\Services\Workflows\Engine\WorkflowRunner;

/** Tell a Loop or Sub-workflow step that one of its child runs finished. */
final readonly class ResumeParentStep
{
    public function __construct(private WorkflowRunner $runner) {}

    /** Handle the event. */
    public function handle(RunCompleted|RunFailed $event): void
    {
        if ($event->run->parent_node_id !== null) {
            $this->runner->resolveChildRun($event->run);
        }
    }
}
