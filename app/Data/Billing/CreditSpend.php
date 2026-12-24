<?php

declare(strict_types=1);

namespace App\Data\Billing;

use App\Models\Billing\CreditGrant;

/** What spending credits took from each grant, and what no grant could pay for. */
final readonly class CreditSpend
{
    /**
     * @param  list<array{grant: CreditGrant, credits: int}>  $allocations
     */
    public function __construct(
        public array $allocations,
        public int $shortfall,
    ) {}
}
