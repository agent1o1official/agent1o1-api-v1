<?php

declare(strict_types=1);

namespace App\Services\Billing\Credits;

use App\Exceptions\Billing\InsufficientCredits;
use App\Exceptions\Workspaces\WorkspaceSuspended;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\UpgradeSuggestion;

/** Check a workspace has the credits to start something before it starts. */
final readonly class CreditGate
{
    public function __construct(
        private CreditWallet $wallet,
        private UsagePeriods $usagePeriods,
        private CreditOverage $overage,
        private CreditHolds $holds,
        private UpgradeSuggestion $upgrades,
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
     * Stop here if the workspace is suspended, or neither its credits nor its overage can cover the credits.
     *
     * Credits set aside for other work going on now don't count as available, unless what starts here waits its turn anyway.
     *
     * @throws InsufficientCredits
     * @throws WorkspaceSuspended
     */
    public function assertCanSpend(Workspace $workspace, int $credits = 1, bool $countHolds = true): void
    {
        throw_if($workspace->isSuspended(), WorkspaceSuspended::class);

        $available = $this->available($workspace);

        if ($available === null) {
            return;
        }

        $held = $countHolds ? $this->holds->heldByOthers($workspace) : 0;

        if ($available - $held >= $credits) {
            return;
        }

        $overageLeft = $this->overage->remainingFor($workspace, $this->usagePeriods->current($workspace));

        // Holds the credits can't cover will run into overage too, so they use up its room.
        if ($overageLeft === null || $overageLeft >= $credits - (max(0, $available) - $held)) {
            return;
        }

        throw new InsufficientCredits($credits, max(0, $available - $held), $this->upgrades->for($workspace));
    }
}
