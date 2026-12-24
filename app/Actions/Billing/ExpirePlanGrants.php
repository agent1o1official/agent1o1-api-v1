<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\PlanGrantStatus;
use App\Models\Billing\PlanGrant;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\UsagePeriods;

/**
 * Close the fixed-term plan grants whose time has run out.
 *
 * A lapsed grant stops entitling at once, but the month's allowance was sized while it was live, so it is resized here instead of at the next period.
 */
final readonly class ExpirePlanGrants
{
    public function __construct(
        private UsagePeriods $usagePeriods,
    ) {}

    /** Expire every lapsed grant once and get how many there were. */
    public function handle(): int
    {
        $expired = 0;

        PlanGrant::query()
            ->where('status', PlanGrantStatus::Active)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->eachById(function (PlanGrant $grant) use (&$expired): void {
                $claimed = PlanGrant::query()->whereKey($grant->id)->where('status', PlanGrantStatus::Active)->update(['status' => PlanGrantStatus::Expired]);

                if ($claimed === 0) {
                    return;
                }

                $this->usagePeriods->sync(Workspace::query()->findOrFail($grant->workspace_id));
                $expired++;
            });

        return $expired;
    }
}
