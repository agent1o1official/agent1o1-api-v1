<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\CheckoutSubscription;
use App\Enums\Billing\BillingInterval;
use App\Enums\Billing\PaymentGateway;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\CheckoutSubscriptionRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Billing\Plan;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Start subscription checkouts. */
final class CheckoutController extends Controller
{
    /** Open a checkout: a page to redirect to, or Razorpay modal options. */
    public function store(CheckoutSubscriptionRequest $request, Workspace $workspace, #[CurrentUser] User $user, CheckoutSubscription $checkoutSubscription): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        $session = $checkoutSubscription->handle(
            $workspace,
            Plan::query()->findOrFail($request->string('plan_id')->toString()),
            $request->enum('interval', BillingInterval::class) ?? BillingInterval::Monthly,
            $user,
            $request->enum('gateway', PaymentGateway::class),
        );

        return ApiResponse::success(['checkout' => $session->toArray(), 'checkout_url' => $session->url]);
    }
}
