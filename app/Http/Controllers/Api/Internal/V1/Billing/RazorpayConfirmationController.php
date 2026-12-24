<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\ConfirmRazorpayOrder;
use App\Actions\Billing\ConfirmRazorpaySubscription;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ConfirmRazorpayRequest;
use App\Http\Resources\Billing\CreditPackResource;
use App\Http\Resources\Billing\PlanGrantResource;
use App\Http\Resources\Billing\SubscriptionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\CreditPack;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Settle Razorpay checkouts as soon as the modal reports success. */
final class RazorpayConfirmationController extends Controller
{
    /** Confirm a subscription or one-time order payment. */
    public function store(ConfirmRazorpayRequest $request, Workspace $workspace, ConfirmRazorpaySubscription $confirmRazorpaySubscription, ConfirmRazorpayOrder $confirmRazorpayOrder): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        if ($request->filled('razorpay_order_id')) {
            $purchase = $confirmRazorpayOrder->handle(
                $workspace,
                $request->string('razorpay_order_id')->toString(),
                $request->string('razorpay_payment_id')->toString(),
                $request->string('razorpay_signature')->toString(),
            );

            return ApiResponse::success($purchase instanceof CreditPack
                ? ['credit_pack' => CreditPackResource::make($purchase)]
                : ['plan_grant' => PlanGrantResource::make($purchase->load('plan'))]);
        }

        $subscription = $confirmRazorpaySubscription->handle(
            $workspace,
            $request->string('razorpay_subscription_id')->toString(),
            $request->string('razorpay_payment_id')->toString(),
            $request->string('razorpay_signature')->toString(),
        );

        return ApiResponse::success(['subscription' => SubscriptionResource::make($subscription->load('plan'))]);
    }
}
