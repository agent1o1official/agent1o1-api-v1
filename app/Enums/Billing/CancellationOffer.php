<?php

declare(strict_types=1);

namespace App\Enums\Billing;

/** What is offered to keep a cancelling subscriber. */
enum CancellationOffer: string
{
    case Discount = 'discount';
    case Downgrade = 'downgrade';
    case Help = 'help';

    /** Determine whether it is accepted here; a downgrade is made by changing plans. */
    public function isAcceptable(): bool
    {
        return $this !== self::Downgrade;
    }
}
