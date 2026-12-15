<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** What a reward gives: credits, or time on a plan. */
enum ReferralRewardType: string
{
    case Credits = 'credits';
    case PlanTime = 'plan_time';
}
