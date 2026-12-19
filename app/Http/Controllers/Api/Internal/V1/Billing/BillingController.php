<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\CreditGrantResource;
use App\Http\Resources\Billing\PlanGrantResource;
use App\Http\Resources\Billing\PlanResource;
use App\Http\Resources\Billing\SubscriptionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\CreditGrant;
use App\Models\Billing\Plan;
use App\Models\Billing\PlanGrant;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\Abuse\FreeCreditPolicy;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Billing\PlanLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Show a workspace's billing at a glance.
 *
 * current_plan is the plan that applies; limits gives each cap beside its usage (a null max is unlimited).
 * credits.available is what gates new work (null is unlimited), net of debt; credits.grants lists
 * where it comes from, in the order it will be spent. free_credits says, on the free plan, whether this
 * workspace gets the free allowance and why not.
 */
final class BillingController extends Controller
{
    /** Show the current plan, subscription and limits. */
    public function show(Workspace $workspace, PlanLimits $planLimits, CreditGate $creditGate, FreeCreditPolicy $freeCredits): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        $plan = $workspace->currentPlan();
        $subscription = $workspace->activeSubscription();
        $planGrant = $workspace->activePlanGrant();

        return ApiResponse::success([
            'current_plan' => $plan instanceof Plan ? PlanResource::make($plan) : null,
            'subscription' => $subscription instanceof Subscription ? SubscriptionResource::make($subscription) : null,
            'plan_grant' => $planGrant instanceof PlanGrant ? PlanGrantResource::make($planGrant) : null,
            'limits' => $planLimits->summary($workspace),
            'free_credits' => $plan instanceof Plan && $plan->price_monthly === 0 && ! $subscription instanceof Subscription && ! $planGrant instanceof PlanGrant
                ? ['eligible' => ($reason = $freeCredits->reasonDenied($workspace)) === null, 'reason' => $reason]
                : null,
            'credits' => [
                'available' => $creditGate->available($workspace),
                'debt' => $workspace->credit_debt,
                'grants' => CreditGrantResource::collection(CreditGrant::query()->where('workspace_id', $workspace->id)->spendable()->get()),
            ],
        ]);
    }
}
