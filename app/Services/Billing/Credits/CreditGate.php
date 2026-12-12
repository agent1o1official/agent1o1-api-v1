<?php

declare(strict_types=1);

namespace App\Services\Billing\Credits;

use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Workspaces\Workspace;

/** Check a workspace has the credits to start something before it starts. */
final readonly class CreditGate
{
    public function __construct(
        private CreditWallet $wallet,
        private UsagePeriods $usagePeriods,
        private CreditOverage $overage,
    ) {}

    /** Get the credits available now, or null when the workspace's plan has no limit. */
    public function available(Workspace $workspace): ?int
    {
        if ($this->usagePeriods->current($workspace)->credits_limit === null) {
            return null;
        }

        return $this->wallet->balance($workspace);
    }

    /**
     * Stop here if neither the workspace's credits nor its overage can cover the credits.
     *
     * @throws InsufficientCredits
     */
    public function assertCanSpend(Workspace $workspace, int $credits = 1): void
    {
        $available = $this->available($workspace);

        if ($available === null || $available >= $credits) {
            return;
        }

        $overageLeft = $this->overage->remainingFor($workspace, $this->usagePeriods->current($workspace));

        if ($overageLeft === null || $overageLeft >= $credits - max(0, $available)) {
            return;
        }

        throw new InsufficientCredits($credits, max(0, $available));
    }
}
