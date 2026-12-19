<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** Where a reward stands: waiting for the team, held until it is due, given, or taken back. */
enum ReferralRewardStatus: string
{
    case AwaitingApproval = 'awaiting_approval';
    case Held = 'held';
    case Granted = 'granted';
    case Revoked = 'revoked';
}
