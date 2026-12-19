<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\ChangePlan;
use App\Actions\Billing\CheckoutLifetimePlan;
use App\Actions\Billing\CheckoutSubscription;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Billing\SubscriptionStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\CheckoutSubscriptionRequest;
use App\Http\Resources\Billing\SubscriptionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Start plan checkouts, or change the plan of a live subscription in place. */
final class CheckoutController extends Controller
{
    /** Open a checkout, a subscription or, for the lifetime interval, one payment: a page to redirect to, or Razorpay modal options. */
    public function store(
        CheckoutSubscriptionRequest $request,
        Workspace $workspace,
        #[CurrentUser] User $user,
        CheckoutSubscription $checkoutSubscription,
        CheckoutLifetimePlan $checkoutLifetimePlan,
        ChangePlan $changePlan,
    ): JsonResponse {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        $plan = Plan::query()->findOrFail($request->string('plan_id')->toString());
        $interval = $request->enum('interval', BillingInterval::class) ?? BillingInterval::Monthly;
        $gateway = $request->enum('gateway', PaymentGateway::class);

        $live = $workspace->liveSubscription();

        if ($interval !== BillingInterval::Lifetime && $live instanceof Subscription && $live->status !== SubscriptionStatus::Incomplete) {
            $subscription = $changePlan->handle($live, $plan, $interval, $gateway);

            return ApiResponse::success(['subscription' => SubscriptionResource::make($subscription->load('plan')), 'checkout' => null, 'checkout_url' => null], 'Plan changed.');
        }

        $session = $interval === BillingInterval::Lifetime
            ? $checkoutLifetimePlan->handle($workspace, $plan, $user, $gateway, $request->returnsToOnboarding())
            : $checkoutSubscription->handle($workspace, $plan, $interval, $user, $gateway, $request->returnsToOnboarding());

        return ApiResponse::success(['checkout' => $session->toArray(), 'checkout_url' => $session->url]);
    }
}
