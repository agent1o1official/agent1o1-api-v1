<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Workflows\Workflow;

/** Replace a workflow's tags. */
final readonly class SyncWorkflowTags
{
    /**
     * Replace them.
     *
     * @param  array<array-key, mixed>  $tagIds
     */
    public function handle(Workflow $workflow, array $tagIds): void
    {
        $workflow->tags()->sync($tagIds);
    }
}
