<?php

declare(strict_types=1);

namespace App\Console\Commands\Auth;

use App\Actions\Auth\ScrubDeletedAccountEvents;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Strip the personal data left by accounts deleted in the past; counts only, unless told to scrub. */
#[Signature('auth:scrub-deleted-accounts {--scrub : Strip the data instead of only counting it}')]
#[Description('Strip the personal data left by deleted accounts')]
final class ScrubDeletedAccountEventsCommand extends Command
{
    /** Execute the console command. */
    public function handle(ScrubDeletedAccountEvents $scrubDeletedAccountEvents): int
    {
        $scrub = $this->option('scrub') === true;
        ['events' => $events, 'sessions' => $sessions] = $scrubDeletedAccountEvents->handle($scrub);

        $this->components->info($scrub
            ? "Scrubbed {$events} security log entries and {$sessions} sessions."
            : "Dry run: {$events} security log entries and {$sessions} sessions would be scrubbed. Run again with --scrub.");

        return self::SUCCESS;
    }
}
