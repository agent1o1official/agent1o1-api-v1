<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** Who is stopped from starting AI work, platform-wide. */
enum SpendKillSwitch: string
{
    case Off = 'off';
    case FreeAndTrial = 'free_and_trial';
    case Everyone = 'everyone';
}
