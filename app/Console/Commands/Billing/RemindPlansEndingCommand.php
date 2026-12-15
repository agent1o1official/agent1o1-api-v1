<?php

declare(strict_types=1);

namespace App\Console\Commands\Billing;

use App\Actions\Billing\RemindPlansEnding;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Remind workspaces whose trial or paid time is about to end. */
#[Signature('billing:remind-ending')]
#[Description('Remind workspaces whose trial or paid time is about to end')]
final class RemindPlansEndingCommand extends Command
{
    /** Execute the console command. */
    public function handle(RemindPlansEnding $remindPlansEnding): int
    {
        $this->components->info("Sent {$remindPlansEnding->handle()} reminders.");

        return self::SUCCESS;
    }
}
