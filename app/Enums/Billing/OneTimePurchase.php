<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** Something bought with one payment instead of a subscription. */
enum OneTimePurchase: string
{
    case CreditPack = 'credit_pack';
    case PlanGrant = 'plan_grant';
}
