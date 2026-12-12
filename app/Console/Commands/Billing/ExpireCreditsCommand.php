<?php

declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Services\Billing\Credits\CreditWallet;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Mark credit grants past their expiry as expired. */
#[Signature('credits:expire')]
#[Description('Expire credit grants that are past their expiry')]
final class ExpireCreditsCommand extends Command
{
    /** Execute the console command. */
    public function handle(CreditWallet $wallet): int
    {
        $this->components->info("{$wallet->expireDue()} credits expired.");

        return self::SUCCESS;
    }
}
