<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Growth\Campaigns;
use App\Services\Admin\Growth\Changelog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Publish scheduled changelog entries and start scheduled campaigns that are due; run every minute. */
#[Signature('super-admin:growth-due')]
#[Description('Publish scheduled changelog entries start scheduled broadcasts and resume held ones')]
final class GrowthDueCommand extends Command
{
    /** Execute the console command. */
    public function handle(Changelog $changelog, Campaigns $campaigns): int
    {
        $published = $changelog->publishDue();
        $started = $campaigns->startDue();
        $resumed = $campaigns->resumeHeld();
        $this->components->info("Published {$published} entries, started {$started} campaigns, resumed {$resumed}.");

        return self::SUCCESS;
    }
}
