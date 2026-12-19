<?php

declare(strict_types=1);

namespace App\Listeners\Workflows;

use App\Events\Workflows\WorkflowPublished;
use App\Services\Workflows\TriggerNodeSync;

/** Bring a workflow's triggers in line with the version that just went live, inside the publish so a failure undoes it. */
final readonly class SyncTriggerNodes
{
    public function __construct(private TriggerNodeSync $sync) {}

    /** Handle the event. */
    public function handle(WorkflowPublished $event): void
    {
        $this->sync->sync($event->workflow, $event->version->graph['nodes'], $event->publisher, $event->previousNodes);
    }
}
