<?php

declare(strict_types=1);

namespace App\Listeners\Admin;

use App\Events\Billing\ReferralSignupsSurged;
use App\Services\Admin\Alerts\SecurityAlerter;
use Illuminate\Support\Facades\Cache;

/** Tell the operators when one referral link signs people up unusually fast, at most once an hour per link. */
final readonly class AlertOnReferralSurge
{
    /**
     * Create a new listener instance.
     */
    public function __construct(private SecurityAlerter $alerter) {}

    /** Handle the event. */
    public function handle(ReferralSignupsSurged $event): void
    {
        if (! Cache::add("admin-alerts:referral-velocity:{$event->code->id}", true, now()->addHour())) {
            return;
        }

        $this->alerter->raise('referral_velocity', "Referral code {$event->code->code} brought {$event->signupsLastHour} sign-ups in the last hour", [
            'referral_code' => $event->code->code,
            'referrer_id' => $event->code->user_id,
            'signups_last_hour' => $event->signupsLastHour,
        ]);
    }
}
