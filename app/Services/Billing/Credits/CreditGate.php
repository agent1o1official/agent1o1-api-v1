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
     * Stop here if the workspace can't cover the credits.
     *
     * @throws InsufficientCredits
     */
    public function assertCanSpend(Workspace $workspace, int $credits = 1): void
    {
        $available = $this->available($workspace);

        if ($available !== null && $available < $credits) {
            throw new InsufficientCredits($credits, max(0, $available));
        }
    }
}
