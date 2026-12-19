<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** How far someone who joined with a link has come: signed up, verified, used the product, paid, or ruled out. */
enum ReferralStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Activated = 'activated';
    case Converted = 'converted';
    case Rejected = 'rejected';
}
