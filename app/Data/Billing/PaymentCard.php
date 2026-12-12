<?php

declare(strict_types=1);

namespace App\Data\Billing;

/** What a gateway tells about the card a subscription pays with: its fingerprint and credit, debit or prepaid. */
final readonly class PaymentCard
{
    public function __construct(
        public ?string $fingerprint,
        public ?string $funding,
    ) {}
}
