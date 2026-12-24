<?php

declare(strict_types=1);

namespace App\Exceptions\Billing;

use App\Exceptions\ApiException;

/** Thrown when a workspace has too few credits to start something. */
final class InsufficientCredits extends ApiException
{
    /**
     * Create a new exception instance.
     *
     * @param  ?array{plan_id: string, slug: string, name: string, credits_monthly: int, price_monthly: ?int}  $upgrade
     */
    public function __construct(
        public readonly int $creditsNeeded,
        public readonly int $creditsAvailable,
        public readonly ?array $upgrade = null,
    ) {
        parent::__construct('Not enough credits. Upgrade your plan or buy more credits to continue.');
    }

    /** Get the HTTP status: payment required. */
    public function status(): int
    {
        return 402;
    }

    /**
     * Get what was needed, what is left, and the plan that would cover it.
     *
     * @return array{code: string, credits_needed: int, credits_available: int, upgrade: ?array{plan_id: string, slug: string, name: string, credits_monthly: int, price_monthly: ?int}}
     */
    public function errors(): array
    {
        return ['code' => 'insufficient_credits', 'credits_needed' => $this->creditsNeeded, 'credits_available' => $this->creditsAvailable, 'upgrade' => $this->upgrade];
    }
}
