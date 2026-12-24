<?php

declare(strict_types=1);

namespace App\Console\Commands\Auth;

use App\Services\Auth\DataExports;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Delete the data export files past their download window. */
#[Signature('data-exports:expire')]
#[Description('Delete data export files past their download window')]
final class ExpireDataExportsCommand extends Command
{
    /** Execute the console command. */
    public function handle(DataExports $exports): int
    {
        $this->components->info("Deleted {$exports->expire()} data exports.");

        return self::SUCCESS;
    }
}
