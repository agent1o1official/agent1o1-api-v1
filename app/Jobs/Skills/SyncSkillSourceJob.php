<?php

declare(strict_types=1);

namespace App\Jobs\Skills;

use App\Enums\Skills\SkillSourceStatus;
use App\Models\Skills\SkillSource;
use App\Services\Skills\Sources\SkillSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Str;
use Throwable;

/** Sync one skill repository; one at a time per source. */
#[Timeout(85)]
#[Tries(1)]
#[UniqueFor(300)]
final class SyncSkillSourceJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $sourceId,
        public bool $force = false,
    ) {}

    /** Get the id that keeps one sync per source in the queue. */
    public function uniqueId(): string
    {
        return $this->sourceId;
    }

    /** Execute the job. */
    public function handle(SkillSync $sync): void
    {
        $source = SkillSource::query()->find($this->sourceId);

        if ($source !== null) {
            $sync->sync($source, $this->force);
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
