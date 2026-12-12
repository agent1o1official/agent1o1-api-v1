<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Enums\Billing\PlanLimit;
use App\Exceptions\ApiException;

/** Thrown when creating something would go over the workspace plan's cap. */
final class PlanLimitExceeded extends ApiException
{
    public function __construct(
        public readonly PlanLimit $limit,
        public readonly int $max,
    ) {
        parent::__construct("Your plan allows {$max} {$limit->label()}. Upgrade to add more.");
    }

    /** Get the HTTP status: payment required. */
    public function status(): int
    {
        return 402;
    }

    /**
     * Get which limit was hit.
     *
     * @return array{limit: string, max: int}
     */
    public function errors(): array
    {
        return ['limit' => $this->limit->value, 'max' => $this->max];
    }
}
