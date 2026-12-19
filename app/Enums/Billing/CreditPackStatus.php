<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** Where a credit pack purchase stands. */
enum CreditPackStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Refunded = 'refunded';
}
