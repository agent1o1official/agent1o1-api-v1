<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Revenue\RevenueMetrics;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Record the day's revenue figures, so history survives later price changes; run nightly. */
#[Signature('super-admin:revenue-snapshot {--date= : The day to record, today when left out}')]
#[Description('Record the day\'s revenue figures for the super admin dashboard')]
final class RevenueSnapshotCommand extends Command
{
    /** Execute the console command. */
    public function handle(RevenueMetrics $metrics): int
    {
        $date = $this->option('date');
        $snapshot = $metrics->snapshot(is_string($date) && $date !== '' ? now()->parse($date) : null);
        $this->components->info("Recorded {$snapshot->date->toDateString()}: MRR {$snapshot->mrr_cents} cents.");

        return self::SUCCESS;
    }
}
