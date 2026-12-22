<?php

declare(strict_types=1);

namespace App\Console\Commands\Notifications;

use App\Actions\Notifications\ScrubDeliveryErrors;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Remove channel URLs from the delivery errors already stored, once after deploying. */
#[Signature('notifications:scrub-delivery-errors')]
#[Description('Remove URLs from stored notification delivery errors')]
final class ScrubDeliveryErrorsCommand extends Command
{
    /** Execute the console command. */
    public function handle(ScrubDeliveryErrors $scrubDeliveryErrors): int
    {
        $this->components->info("Scrubbed {$scrubDeliveryErrors->handle()} errors.");

        return self::SUCCESS;
    }
}
