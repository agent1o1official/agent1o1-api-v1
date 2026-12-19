<?php

declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Actions\Billing\ExpirePlanGrants;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Expire fixed-term plan grants whose time has run out and resize their workspaces' allowance. */
#[Signature('billing:expire-plan-grants')]
#[Description('Expire lapsed fixed-term plan grants and resize their workspaces\' allowance')]
final class ExpirePlanGrantsCommand extends Command
{
    /** Execute the console command. */
    public function handle(ExpirePlanGrants $expirePlanGrants): int
    {
        $this->components->info("Expired {$expirePlanGrants->handle()} plan grants.");

        return self::SUCCESS;
    }
}
