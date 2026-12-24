<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Operations\OperationsBoard;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Add the built-in operations tasks that are missing, leaving changed ones alone; run it after a deploy that brings new ones. */
#[Signature('super-admin:operations-sync')]
#[Description('Add the built-in operations tasks that are missing')]
final class OperationsSyncCommand extends Command
{
    /** Execute the console command. */
    public function handle(OperationsBoard $board): int
    {
        $this->components->info("Added {$board->sync()} operations tasks.");

        return self::SUCCESS;
    }
}
