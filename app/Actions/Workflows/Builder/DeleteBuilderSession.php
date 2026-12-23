<?php

declare(strict_types=1);

namespace App\Actions\Workflows\Builder;

use App\Models\Workflows\WorkflowBuilderSession;

/** Delete a builder session with its messages and history. */
final readonly class DeleteBuilderSession
{
    /** Delete it. */
    public function handle(WorkflowBuilderSession $session): void
    {
        $session->delete();
    }
}
