<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** What a reward gives: credits, time on a plan, money off the next Stripe invoices, or a longer free trial. */
enum ReferralRewardType: string
{
    case Credits = 'credits';
    case PlanTime = 'plan_time';
    case InvoiceCredit = 'invoice_credit';
    case TrialDays = 'trial_days';
}
