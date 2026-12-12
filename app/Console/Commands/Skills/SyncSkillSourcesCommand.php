<?php

declare(strict_types=1);

namespace App\Console\Commands\Skills;

use App\Enums\Skills\SkillSourceStatus;
use App\Jobs\Skills\SyncSkillSourceJob;
use App\Models\Skills\SkillSource;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Queue a check of every skill repository; only the ones whose branch moved are imported again. */
#[Signature('skills:sync-sources')]
#[Description('Queue a check of every skill repository; only ones whose branch moved are imported again')]
final class SyncSkillSourcesCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $count = 0;

        SkillSource::query()->whereNot('status', SkillSourceStatus::Syncing)->each(function (SkillSource $source) use (&$count): void {
            dispatch(new SyncSkillSourceJob($source->id));
            $count++;
        });

        $this->components->info("Queued {$count} skill source sync(s).");

        return self::SUCCESS;
    }
}
