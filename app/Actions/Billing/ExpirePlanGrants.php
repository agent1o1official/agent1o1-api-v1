<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\PlanGrantStatus;
use App\Models\Billing\PlanGrant;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\UsagePeriods;

/**
 * Mark granted plans past their end as expired, and resize each workspace's allowance to the plan it has left.
 */
final readonly class ExpirePlanGrants
{
    /**
     * Create a new action instance.
     */
    public function __construct(private UsagePeriods $usagePeriods) {}

    /**
     * Handle the grants that ended and get how many expired.
     */
    public function handle(): int
    {
        $expired = 0;

        PlanGrant::query()
            ->where('status', PlanGrantStatus::Active)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->eachById(function (PlanGrant $grant) use (&$expired): void {
                $grant->update(['status' => PlanGrantStatus::Expired]);
                $this->usagePeriods->sync(Workspace::query()->findOrFail($grant->workspace_id));
                $expired++;
            });

        return $expired;
    }
}
