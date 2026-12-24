<?php

declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Services\Billing\Referrals\Referrals;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Move referrals on and give the rewards that are due; run every ten minutes. */
#[Signature('referrals:advance')]
#[Description('Move referrals on and give rewards that are due')]
final class AdvanceReferralsCommand extends Command
{
    /** Execute the console command. */
    public function handle(Referrals $referrals): int
    {
        $this->components->info("Gave {$referrals->advanceAll()} rewards.");

        return self::SUCCESS;
    }
}
