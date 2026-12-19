<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\System\ChannelWatch;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Open channels whose launch is due, and pause or bring back channels by how their messages go. */
#[Signature('super-admin:watch-channels')]
#[Description('Launch due channels, and pause or bring back failing ones')]
final class WatchChannelsCommand extends Command
{
    /** Execute the console command. */
    public function handle(ChannelWatch $watch): int
    {
        $this->components->info("Launched {$watch->launchDue()}, paused {$watch->pauseFailing()}, brought back {$watch->bringBack()} channels.");

        return self::SUCCESS;
    }
}
