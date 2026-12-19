<?php

declare(strict_types=1);

namespace App\Events\Billing;

use App\Models\Billing\ReferralCode;
use Illuminate\Foundation\Events\Dispatchable;

/** One referral link brought more sign-ups in the last hour than its programme allows before someone takes a look. */
final readonly class ReferralSignupsSurged
{
    use Dispatchable;

    public function __construct(
        public ReferralCode $code,
        public int $signupsLastHour,
    ) {}
}
