<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\ConfirmRazorpaySubscription;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ConfirmRazorpayRequest;
use App\Http\Resources\Billing\SubscriptionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Settle Razorpay checkouts as soon as the modal reports success. */
final class RazorpayConfirmationController extends Controller
{
    /** Confirm the subscription payment. */
    public function store(ConfirmRazorpayRequest $request, Workspace $workspace, ConfirmRazorpaySubscription $confirmRazorpaySubscription): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        $subscription = $confirmRazorpaySubscription->handle(
            $workspace,
            $request->string('razorpay_subscription_id')->toString(),
            $request->string('razorpay_payment_id')->toString(),
            $request->string('razorpay_signature')->toString(),
        );

        return ApiResponse::success(['subscription' => SubscriptionResource::make($subscription->load('plan'))]);
    }
}
