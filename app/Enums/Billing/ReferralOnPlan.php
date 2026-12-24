<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** What a plan time reward does when its winner is already on as good a plan: give credits instead, take its price off their next invoice (credits when they do not pay through Stripe), add the time anyway, or give nothing. */
enum ReferralOnPlan: string
{
    case Credits = 'credits';
    case InvoiceCredit = 'invoice_credit';
    case Extend = 'extend';
    case Skip = 'skip';
}
