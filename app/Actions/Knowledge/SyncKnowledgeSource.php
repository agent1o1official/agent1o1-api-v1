<?php

declare(strict_types=1);

namespace App\Actions\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceStatus;
use App\Jobs\Knowledge\SyncKnowledgeSourceJob;
use App\Models\Knowledge\KnowledgeSource;

/** Queue a sync of a knowledge source now. */
final readonly class SyncKnowledgeSource
{
    /** Mark it pending and queue the sync. */
    public function handle(KnowledgeSource $source): void
    {
        $source->forceFill(['status' => KnowledgeSourceStatus::Pending])->save();

        dispatch(new SyncKnowledgeSourceJob($source->id));
    }
}
