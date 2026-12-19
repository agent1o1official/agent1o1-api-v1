<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Services\Admin\Intelligence\Forecasts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Record the day's forecasts and fill in what really happened on past ones, so forecasts are judged on their record; run nightly. */
#[Signature('super-admin:record-forecasts')]
#[Description('Record today\'s revenue and spend forecasts and score past ones against what happened')]
final class RecordForecastsCommand extends Command
{
    /** Execute the console command. */
    public function handle(Forecasts $forecasts): int
    {
        $result = $forecasts->record();
        $this->components->info("Recorded {$result['recorded']} forecast points and scored {$result['scored']}.");

        return self::SUCCESS;
    }
}
