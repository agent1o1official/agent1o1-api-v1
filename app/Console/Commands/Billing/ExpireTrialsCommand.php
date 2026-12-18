<?php

declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Actions\Billing\ResyncEndedTrials;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Re-sync subscriptions whose trial ended but still read trialing, in case the gateway's webhook was missed. */
#[Signature('billing:expire-trials')]
#[Description('Re-sync subscriptions whose trial has ended but still read trialing')]
final class ExpireTrialsCommand extends Command
{
    /** Execute the console command. */
    public function handle(ResyncEndedTrials $resync): int
    {
        $result = $resync->handle();

        $this->components->info("Re-synced {$result['synced']} ended trials.".($result['failed'] > 0 ? " {$result['failed']} could not reach their gateway and are tried again next run." : ''));

        return self::SUCCESS;
    }
}
