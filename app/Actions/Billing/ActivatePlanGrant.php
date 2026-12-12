<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Notifications\SendNotification;
use App\Enums\Billing\PlanGrantStatus;
use App\Models\Billing\PlanGrant;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\PlanPurchased;
use App\Services\Billing\Credits\UsagePeriods;

/** Put a workspace on a plan it bought for life, or was given. */
final readonly class ActivatePlanGrant
{
    public function __construct(
        private UsagePeriods $usagePeriods,
        private SendNotification $sendNotification,
    ) {}

    /** Turn the grant on and resize the workspace's allowance to its plan; doing it twice changes nothing. */
    public function handle(PlanGrant $grant): void
    {
        if ($grant->status === PlanGrantStatus::Active) {
            return;
        }

        $grant->update(['status' => PlanGrantStatus::Active, 'granted_at' => now()]);

        $workspace = Workspace::query()->findOrFail($grant->workspace_id);

        $this->usagePeriods->sync($workspace);

        if ($grant->plan !== null) {
            $this->sendNotification->handle($workspace->ownersAndAdmins(), new PlanPurchased($workspace, $grant->plan->name));
        }
    }
}
