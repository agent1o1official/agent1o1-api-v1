<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** Where a plan grant stands. */
enum PlanGrantStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Revoked = 'revoked';
    case Expired = 'expired';
}
