<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Models\Workflows\Workflow;

/** Declare the fields a workflow's run form asks for. */
final readonly class UpdateWorkflowInterface
{
    /**
     * Save the fields; an empty list removes the declaration, so the form is read from the graph again.
     *
     * @param  array<array-key, mixed>  $fields
     */
    public function handle(Workflow $workflow, array $fields): Workflow
    {
        $workflow->update(['input_schema' => $fields === [] ? null : ['fields' => $fields]]);

        return $workflow->refresh();
    }
}
