<?php

declare(strict_types=1);

namespace App\Actions\Workflows\Builder;

use App\Enums\Workflows\BuilderSessionStatus;
use App\Models\Workflows\WorkflowBuilderSession;

/** Rename, archive or unarchive a builder session. */
final readonly class UpdateBuilderSession
{
    /** Save what is given; unarchiving a promoted session keeps it promoted. */
    public function handle(WorkflowBuilderSession $session, ?string $title = null, ?BuilderSessionStatus $status = null): WorkflowBuilderSession
    {
        if ($status === BuilderSessionStatus::Active && $session->workflow_id !== null) {
            $status = BuilderSessionStatus::Promoted;
        }

        $session->update(array_filter(['title' => $title, 'status' => $status], fn (string|BuilderSessionStatus|null $value): bool => $value !== null));

        return $session;
    }
}
