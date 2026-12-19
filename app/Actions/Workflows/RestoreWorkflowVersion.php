<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Exceptions\Workflows\WorkflowInvalid;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowVersion;
use Illuminate\Support\Facades\DB;

/** Copy a published version back into the draft; nothing goes live until it is published again. */
final readonly class RestoreWorkflowVersion
{
    public function __construct(private ReplaceWorkflowGraph $replaceGraph) {}

    /**
     * Restore it; restoring the live version discards the draft's changes.
     *
     * @throws WorkflowInvalid
     */
    public function handle(Workflow $workflow, WorkflowVersion $version): void
    {
        DB::transaction(function () use ($workflow, $version): void {
            $this->replaceGraph->handle($workflow, $version->editorGraph());

            if ($version->id === $workflow->current_version_id) {
                $workflow->forceFill(['has_unpublished_changes' => false])->save();
            }
        });
    }
}
