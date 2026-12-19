<?php

declare(strict_types=1);

namespace App\Console\Commands\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceStatus;
use App\Jobs\Knowledge\SyncKnowledgeSourceJob;
use App\Models\Knowledge\KnowledgeSource;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Queue a sync of every knowledge source not synced within the interval. */
#[Signature('knowledge:sync-sources')]
#[Description('Queue a sync of every knowledge source not synced within the interval')]
final class SyncKnowledgeSourcesCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $count = 0;

        KnowledgeSource::query()
            ->whereNot('status', KnowledgeSourceStatus::Syncing)
            ->where(fn (Builder $query): Builder => $query->whereNull('last_synced_at')->orWhere('last_synced_at', '<=', now()->subMinutes(config()->integer('knowledge.sources.sync_every_minutes', 60))))
            ->each(function (KnowledgeSource $source) use (&$count): void {
                dispatch(new SyncKnowledgeSourceJob($source->id));
                $count++;
            });

        $this->components->info("Queued {$count} knowledge source sync(s).");

        return self::SUCCESS;
    }
}
