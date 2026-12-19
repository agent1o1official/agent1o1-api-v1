<?php

declare(strict_types=1);

namespace App\Listeners\Workflows;

use App\Events\Approvals\ApprovalResolved;
use App\Services\Workflows\Engine\WorkflowRunner;

/** Carry on or fail the workflow step an approval was holding. */
final readonly class ResolveApprovedStep
{
    public function __construct(private WorkflowRunner $runner) {}

    /** Handle the event. */
    public function handle(ApprovalResolved $event): void
    {
        $this->runner->resolveApproval($event->approval);
    }
}
