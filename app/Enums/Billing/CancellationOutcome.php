<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** How a cancellation attempt ended. */
enum CancellationOutcome: string
{
    case Canceled = 'canceled';
    case DiscountAccepted = 'discount_accepted';
    case HelpRequested = 'help_requested';
}
