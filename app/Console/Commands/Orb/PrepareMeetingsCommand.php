<?php

declare(strict_types=1);

namespace App\Console\Commands\Orb;

use App\Services\Orb\Meetings\MeetingPreparer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Prepare members for the meetings about to start; run every five minutes. */
#[Signature('orb:prepare-meetings')]
#[Description('Run Meeting prep tasks for meetings about to start')]
final class PrepareMeetingsCommand extends Command
{
    /** Execute the console command. */
    public function handle(MeetingPreparer $preparer): int
    {
        $this->components->info("Prepared {$preparer->prepareDue()} meetings.");

        return self::SUCCESS;
    }
}
