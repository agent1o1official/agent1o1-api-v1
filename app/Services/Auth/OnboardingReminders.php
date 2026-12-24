<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\Auth\User;
use App\Notifications\Auth\FinishOnboarding;
use Illuminate\Support\Collection;

/** Remind people who signed up in the last week, left onboarding unfinished and haven't been back for a day; each is reminded once. */
final readonly class OnboardingReminders
{
    public const int IDLE_HOURS = 24;

    public const int MAX_ACCOUNT_AGE_DAYS = 7;

    public function __construct(private Onboarding $onboarding) {}

    /** Send every reminder that is due, getting how many went out. */
    public function sendDue(): int
    {
        $sent = 0;

        User::query()->whereNull('onboarding_completed_at')->whereNull('onboarding_dismissed_at')->whereNull('onboarding_reminder_sent_at')->whereNull('suspended_at')
            ->where('created_at', '>=', now()->subDays(self::MAX_ACCOUNT_AGE_DAYS))->where('updated_at', '<=', now()->subHours(self::IDLE_HOURS))
            ->chunkById(100, function (Collection $users) use (&$sent): void {
                foreach ($users as $user) {
                    if (User::query()->whereKey($user->id)->whereNull('onboarding_reminder_sent_at')->update(['onboarding_reminder_sent_at' => now()]) === 0) {
                        continue;
                    }

                    $user->notify(new FinishOnboarding($this->onboarding->stepsToFirstAutomation($user)));
                    $sent++;
                }
            });

        return $sent;
    }
}
