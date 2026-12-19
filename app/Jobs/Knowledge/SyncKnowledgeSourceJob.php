<?php

declare(strict_types=1);

namespace App\Jobs\Knowledge;

use App\Models\Knowledge\KnowledgeSource;
use App\Services\Knowledge\Sources\KnowledgeSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;

/** Read one batch of a knowledge source and queue its changed documents; one at a time per source. */
#[Timeout(85)]
#[Tries(1)]
#[UniqueFor(600)]
final class SyncKnowledgeSourceJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $sourceId,
    ) {}

    /** Get the id that keeps one sync per source in the queue. */
    public function uniqueId(): string
    {
        return $this->sourceId;
    }

    /** Execute the job. */
    public function handle(KnowledgeSync $sync): void
    {
        $source = KnowledgeSource::query()->find($this->sourceId);

        if ($source !== null) {
            $sync->sync($source);
        }
    }
}
