<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** Why a workspace holds a plan without a subscription. */
enum PlanGrantSource: string
{
    case LifetimePurchase = 'lifetime_purchase';
    case Manual = 'manual';
    case Promo = 'promo';
    case Referral = 'referral';
}
