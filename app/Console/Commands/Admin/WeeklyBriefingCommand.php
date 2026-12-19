<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Notifications\Admin\WeeklyBriefingMessage;
use App\Services\Admin\Intelligence\WeeklyBriefing;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/** Email the weekly briefing to its own recipients, else the super admin alert recipients; run on Monday mornings. */
#[Signature('super-admin:weekly-briefing')]
#[Description('Email the weekly business briefing to the super admin alert recipients')]
final class WeeklyBriefingCommand extends Command
{
    /** Execute the console command. */
    public function handle(WeeklyBriefing $briefing): int
    {
        /** @var list<string> $recipients */
        $recipients = config()->array('intelligence.briefing.recipients', []) ?: config()->array('super_admin_alerts.recipients.mail', []);

        if ($recipients === []) {
            $this->components->warn('No alert recipients are set, so there is nobody to send the briefing to.');

            return self::SUCCESS;
        }

        Notification::route('mail', $recipients)->notify(new WeeklyBriefingMessage($briefing->build()));
        $this->components->info('Briefing sent.');

        return self::SUCCESS;
    }
}
