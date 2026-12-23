<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Workflows\Workflow;

/** Change a workflow's details, never its steps. */
final readonly class UpdateWorkflow
{
    /**
     * Save the changes.
     *
     * @param  array{name?: string, slug?: string, description?: ?string, allow_slack_runs?: bool, folder_id?: ?string}  $changes
     */
    public function handle(Workflow $workflow, array $changes): Workflow
    {
        $workflow->update($changes);

        return $workflow;
    }
}
