<?php

declare(strict_types=1);

namespace App\Console\Commands\Workflows;

use App\Enums\Workflows\BuilderSessionStatus;
use App\Models\Workflows\WorkflowBuilderSession;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Archive builder sessions nobody touched for the configured number of days. */
#[Signature('workflows:archive-idle-builder-sessions')]
#[Description('Archive workflow builder sessions left idle')]
final class ArchiveIdleBuilderSessionsCommand extends Command
{
    /** Execute the console command. */
    public function handle(): int
    {
        $archived = WorkflowBuilderSession::query()
            ->whereNot('status', BuilderSessionStatus::Archived)
            ->where('last_activity_at', '<', now()->subDays(config()->integer('workflows.builder.archive_after_days')))
            ->update(['status' => BuilderSessionStatus::Archived, 'updated_at' => now()]);

        $this->components->info("{$archived} idle builder sessions archived.");

        return self::SUCCESS;
    }
}
