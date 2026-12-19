<?php

declare(strict_types=1);

namespace App\Console\Commands\Auth;

use App\Services\Auth\OnboardingReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Remind new members who left onboarding unfinished; run hourly. */
#[Signature('onboarding:remind')]
#[Description('Remind new members who left onboarding unfinished')]
final class SendOnboardingRemindersCommand extends Command
{
    /** Execute the console command. */
    public function handle(OnboardingReminders $reminders): int
    {
        $this->components->info("Sent {$reminders->sendDue()} reminders.");

        return self::SUCCESS;
    }
}
