<?php

declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Actions\Billing\ExpirePlanGrants;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Mark granted plans past their end as expired and shrink the allowance they gave. */
#[Signature('billing:expire-plan-grants')]
#[Description('Expire granted plans that are past their end')]
final class ExpirePlanGrantsCommand extends Command
{
    /** Execute the console command. */
    public function handle(ExpirePlanGrants $expire): int
    {
        $this->components->info("{$expire->handle()} plan grants expired.");

        return self::SUCCESS;
    }
}
