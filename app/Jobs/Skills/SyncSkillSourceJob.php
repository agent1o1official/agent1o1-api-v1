<?php

declare(strict_types=1);

namespace App\Jobs\Skills;

use App\Enums\Skills\SkillSourceStatus;
use App\Models\Skills\SkillSource;
use App\Services\Skills\Sources\SkillSync;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sync one skill repository; one at a time per source.
 *
 * A forced sync queues beside an unforced one, and waits for a running sync or edit to finish rather than being dropped.
 */
#[Timeout(85)]
#[Tries(40)]
#[UniqueFor(300)]
#[FailOnTimeout(true)]
#[MaxExceptions(1)]
final class SyncSkillSourceJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $sourceId,
        public bool $force = false,
    ) {}

    /** Get the id that keeps one waiting sync of each kind per source in the queue. */
    public function uniqueId(): string
    {
        return $this->sourceId.($this->force ? ':force' : '');
    }

    /** Execute the job. */
    public function handle(SkillSync $sync): void
    {
        $source = SkillSource::query()->find($this->sourceId);

        if ($source !== null && ! $sync->sync($source, $this->force) && $this->force) {
            $this->release(10);
        }
    }

    /** Keep a sync that didn't finish on the source. */
    public function failed(?Throwable $exception): void
    {
        SkillSource::query()->whereKey($this->sourceId)->update([
            'status' => SkillSourceStatus::Failed,
            'last_error' => Str::limit($exception instanceof Throwable ? SkillSync::failure($exception) : 'Skill sync did not finish. Try syncing again.', 500),
        ]);
    }
}
