<?php

declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Actions\Billing\SyncEndedTrials;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Re-read from their gateway the subscriptions still marked as trialing after their trial ended. */
#[Signature('billing:sync-ended-trials')]
#[Description('Re-read subscriptions still marked as trialing after their trial ended')]
final class SyncEndedTrialsCommand extends Command
{
    /** Execute the console command. */
    public function handle(SyncEndedTrials $syncEndedTrials): int
    {
        $this->components->info("Synced {$syncEndedTrials->handle()} ended trials.");

        return self::SUCCESS;
    }
}
