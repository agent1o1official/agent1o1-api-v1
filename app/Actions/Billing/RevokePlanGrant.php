<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Billing\PlanGrantStatus;
use App\Models\Billing\PlanGrant;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Credits\UsagePeriods;
use Illuminate\Support\Facades\DB;

/** Take a granted plan away. */
final readonly class RevokePlanGrant
{
    public function __construct(
        private UsagePeriods $usagePeriods,
    ) {}

    /** Turn the grant off and resize the workspace's allowance to whatever plan is left. */
    public function handle(PlanGrant $grant): void
    {
        if ($grant->status === PlanGrantStatus::Revoked) {
            return;
        }

        // Together, so a failed resize leaves the grant active for a retry rather than revoked with its credits.
        DB::transaction(function () use ($grant): void {
            $grant->update(['status' => PlanGrantStatus::Revoked]);
            $this->usagePeriods->sync(Workspace::query()->findOrFail($grant->workspace_id));
        });
    }
}
