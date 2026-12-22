<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Notifications\SendNotification;
use App\Enums\Billing\PlanGrantSource;
use App\Enums\Billing\PlanGrantStatus;
use App\Models\Billing\PlanGrant;
use App\Models\Workspaces\Workspace;
use App\Notifications\Billing\PlanPurchased;
use App\Services\Billing\Credits\UsagePeriods;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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

        $workspace = Workspace::query()->findOrFail($grant->workspace_id);

        // Together, so a failed resize leaves the grant pending for a retry rather than active without its credits.
        DB::transaction(function () use ($grant, $workspace): void {
            $grant->update(['status' => PlanGrantStatus::Active, 'granted_at' => now()]);
            $this->usagePeriods->sync($workspace);
        });

        $this->warnOfSecondPurchase($grant);

        if ($grant->plan !== null) {
            $this->sendNotification->handle($workspace->ownersAndAdmins(), new PlanPurchased($workspace, $grant->plan->name));
        }
    }

    /** Flag a plan bought for life twice; the money is only returned by a person. */
    private function warnOfSecondPurchase(PlanGrant $grant): void
    {
        if ($grant->source !== PlanGrantSource::LifetimePurchase) {
            return;
        }

        $earlier = PlanGrant::query()->whereKeyNot($grant->id)->where('workspace_id', $grant->workspace_id)->where('plan_id', $grant->getAttribute('plan_id'))
            ->where('source', PlanGrantSource::LifetimePurchase)->where('status', PlanGrantStatus::Active)->pluck('id');

        if ($earlier->isNotEmpty()) {
            Log::critical('A plan was bought for life twice; refund one purchase by hand', ['workspace_id' => $grant->workspace_id, 'new' => $grant->id, 'earlier' => $earlier->all()]);
        }
    }
}
