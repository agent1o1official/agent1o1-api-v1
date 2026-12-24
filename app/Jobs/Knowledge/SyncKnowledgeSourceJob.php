<?php

declare(strict_types=1);

namespace App\Jobs\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceStatus;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Knowledge\Sources\KnowledgeSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Throwable;

/** Read one batch of a knowledge source and queue its changed documents; one at a time per source. */
#[Timeout(85)]
#[Tries(1)]
#[UniqueFor(600)]
#[FailOnTimeout]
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

    /** Keep a sync that didn't finish on the source, so it isn't left syncing and never picked up again. */
    public function failed(?Throwable $exception): void
    {
        KnowledgeSource::query()->whereKey($this->sourceId)->update([
            'status' => KnowledgeSourceStatus::Failed,
            'last_error' => 'The sync did not finish. Try syncing it again.',
        ]);
    }
}
