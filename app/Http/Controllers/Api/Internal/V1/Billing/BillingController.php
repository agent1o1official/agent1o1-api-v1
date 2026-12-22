<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\CreditGrantResource;
use App\Http\Resources\Billing\PlanGrantResource;
use App\Http\Resources\Billing\PlanResource;
use App\Http\Resources\Billing\SubscriptionResource;
use App\Http\Resources\Billing\UsagePeriodResource;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Abuse\FreeCreditPolicy;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Billing\Credits\CreditWallet;
use App\Services\Billing\Credits\UsagePeriods;
use App\Services\Billing\PlanLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Show a workspace's billing at a glance.
 *
 * current_plan is the plan that applies; limits gives each cap beside its usage (a null max is unlimited).
 * credits.available is what gates new work (null is unlimited), net of debt; credits.total is what the
 * period had to spend, used credits included; credits.grants lists where it comes from, in the order it
 * will be spent. usage_period says when the allowance resets and how much was used so far. free_credits says, on the free plan, whether this
 * workspace gets the free allowance and why not.
 */
final class BillingController extends Controller
{
    /** Show the current plan, subscription and limits. */
    public function show(Workspace $workspace, PlanLimits $planLimits, CreditGate $creditGate, CreditWallet $wallet, UsagePeriods $usagePeriods, FreeCreditPolicy $freeCredits): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        $plan = $workspace->currentPlan();
        $subscription = $workspace->activeSubscription();
        $planGrant = $workspace->activePlanGrant();
        $period = $usagePeriods->current($workspace);

        return ApiResponse::success([
            'current_plan' => $plan instanceof Plan ? PlanResource::make($plan) : null,
            'subscription' => $subscription instanceof Subscription ? SubscriptionResource::make($subscription) : null,
            'dunning' => $this->dunning($workspace),
            'plan_grant' => $planGrant instanceof PlanGrant ? PlanGrantResource::make($planGrant) : null,
            'limits' => $planLimits->summary($workspace),
            'free_credits' => $plan instanceof Plan && $plan->price_monthly === 0 && ! $subscription instanceof Subscription && ! $planGrant instanceof PlanGrant
                ? ['eligible' => ($reason = $freeCredits->reasonDenied($workspace)) === null, 'reason' => $reason]
                : null,
            'usage_period' => UsagePeriodResource::make($period),
            'credits' => [
                'available' => $creditGate->available($workspace),
                'total' => $period->credits_limit === null ? null : $wallet->periodTotal($workspace, $period),
                'debt' => $workspace->credit_debt,
                'grants' => CreditGrantResource::collection(CreditGrant::query()->where('workspace_id', $workspace->id)->spendable()->get()),
            ],
        ]);
    }

    /**
     * Get where a failing payment stands while the gateway keeps retrying, or null when nothing is failing.
     *
     * @return ?array{started_at: string, attempts: int, invoice_id: ?string, next_attempt_at: ?string, gateway: string}
     */
    private function dunning(Workspace $workspace): ?array
    {
        $subscription = $workspace->liveSubscription();

        if (! $subscription instanceof Subscription || $subscription->dunning_started_at === null) {
            return null;
        }

        return [
            'started_at' => $subscription->dunning_started_at->toIso8601String(),
            'attempts' => $subscription->dunning_attempts,
            'invoice_id' => $subscription->dunning_invoice_id,
            'next_attempt_at' => $subscription->dunning_next_attempt_at?->toIso8601String(),
            'gateway' => $subscription->gateway->value,
        ];
    }
}
