<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Intelligence\Recommendations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Work out the super admin recommendations again; run daily. */
#[Signature('super-admin:recommend')]
#[Description('Work out the super admin recommendations from the latest data')]
final class RecommendCommand extends Command
{
    /** Execute the console command. */
    public function handle(Recommendations $recommendations): int
    {
        $open = $recommendations->refresh();
        $this->components->info("{$open} recommendations open.");

        return self::SUCCESS;
    }
}
