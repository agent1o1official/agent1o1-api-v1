<?php

declare(strict_types=1);

namespace App\Console\Commands\Ai;

use App\Services\Ai\Usage\RollUpModelUsage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Rebuild the latest days of daily model usage from the AI call log. */
#[Signature('ai-usage:rollup {--days= : How many of the latest days to rebuild, at most 31}')]
#[Description('Rebuild the latest days of daily model usage from the AI call log')]
final class RollUpModelUsageCommand extends Command
{
    /** Execute the console command. */
    public function handle(RollUpModelUsage $rollUp): int
    {
        $days = $this->option('days');
        $result = $rollUp->handle(is_numeric($days) ? (int) $days : null);

        $this->components->info("Rebuilt {$result['days']} day(s): {$result['rows']} row(s).");

        return self::SUCCESS;
    }
}
