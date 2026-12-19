<?php

declare(strict_types=1);

namespace App\Events\Workflows;

use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowVersion;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A workflow version went live; fired inside the publish, so a listener that fails undoes it.
 *
 * @phpstan-import-type GraphNode from Workflow
 */
final readonly class WorkflowPublished
{
    use Dispatchable;

    /**
     * @param  list<array<string, mixed>>  $previousNodes  what was live until now
     */
    public function __construct(
        public Workflow $workflow,
        public WorkflowVersion $version,
        public ?User $publisher,
        public array $previousNodes,
    ) {}
}
