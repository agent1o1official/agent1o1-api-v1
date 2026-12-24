<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** Who a reward goes to: the person who shared the link, or the one who joined with it. */
enum ReferralRecipient: string
{
    case Referrer = 'referrer';
    case Referred = 'referred';
}
