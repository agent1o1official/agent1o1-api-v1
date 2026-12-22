<?php

declare(strict_types=1);

namespace App\Console\Commands\Skills;

use App\Enums\Skills\SkillSourceStatus;
use App\Jobs\Skills\SyncSkillSourceJob;
use App\Models\Skills\SkillSource;
use App\Services\Skills\Sources\SkillSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Queue a check of every skill repository; only the ones whose branch moved are imported again. */
#[Signature('skills:sync-sources')]
#[Description('Queue a check of every skill repository; only ones whose branch moved are imported again')]
final class SyncSkillSourcesCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $count = 0;

        // A sync whose worker was killed stays "syncing"; once its lock has run out it is picked up again.
        SkillSource::query()->where(fn (Builder $query): Builder => $query->whereNot('status', SkillSourceStatus::Syncing)->orWhere('updated_at', '<=', now()->subSeconds(SkillSync::LOCK_SECONDS)))->each(function (SkillSource $source) use (&$count): void {
            dispatch(new SyncSkillSourceJob($source->id));
            $count++;
        });

        $this->components->info("Queued {$count} skill source sync(s).");

        return self::SUCCESS;
    }
}
