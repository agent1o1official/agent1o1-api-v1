<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Enums\Billing\CancellationOffer;

/** An offer made to someone about to cancel; a discount has a percent and a number of months. */
final readonly class CancellationOfferData
{
    public function __construct(
        public CancellationOffer $type,
        public ?int $percentOff = null,
        public ?int $months = null,
    ) {}

    /**
     * Get the offer for the API.
     *
     * @return array{type: string, percent_off: ?int, months: ?int}
     */
    public function toArray(): array
    {
        return ['type' => $this->type->value, 'percent_off' => $this->percentOff, 'months' => $this->months];
    }
}
