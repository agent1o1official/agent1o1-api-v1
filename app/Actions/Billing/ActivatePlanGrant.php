<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\PlanGrantStatus;
use App\Models\Billing\PlanGrant;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\UsagePeriods;

/** Put a workspace on a plan it bought for life, or was given. */
final readonly class ActivatePlanGrant
{
    public function __construct(
        private UsagePeriods $usagePeriods,
    ) {}

    /** Turn the grant on and resize the workspace's allowance to its plan; doing it twice changes nothing. */
    public function handle(PlanGrant $grant): void
    {
        if ($grant->status === PlanGrantStatus::Active) {
            return;
        }

        $grant->update(['status' => PlanGrantStatus::Active, 'granted_at' => now()]);

        $this->usagePeriods->sync(Workspace::query()->findOrFail($grant->workspace_id));
    }
}
