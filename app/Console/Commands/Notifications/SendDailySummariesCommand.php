<?php

declare(strict_types=1);

namespace App\Console\Commands\Notifications;

use App\Actions\Notifications\SendDailySummaries;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Send everyone who chose it their daily summary email. */
#[Signature('notifications:send-summaries')]
#[Description('Send the daily notification summaries')]
final class SendDailySummariesCommand extends Command
{
    /** Execute the console command. */
    public function handle(SendDailySummaries $sendDailySummaries): int
    {
        $this->components->info("Sent {$sendDailySummaries->handle()} summaries.");

        return self::SUCCESS;
    }
}
