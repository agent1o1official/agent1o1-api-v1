<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** What earns a reward: the new person verifying, using the product, paying or paying again, the referrer reaching a number of paying people, or the team giving one by hand. */
enum ReferralTrigger: string
{
    case Verified = 'verified';
    case Activated = 'activated';
    case FirstPayment = 'first_payment';
    case RepeatPayment = 'repeat_payment';
    case Milestone = 'milestone';
    case Manual = 'manual';

    /** Determine whether the reward depends on money that can be refunded. */
    public function dependsOnPayment(): bool
    {
        return in_array($this, [self::FirstPayment, self::RepeatPayment, self::Milestone], true);
    }
}
