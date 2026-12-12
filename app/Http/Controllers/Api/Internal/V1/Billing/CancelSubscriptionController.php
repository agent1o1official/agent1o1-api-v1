<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\CancelSubscription;
use App\Enums\Billing\CancellationReason;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\CancelSubscriptionRequest;
use App\Http\Resources\Billing\SubscriptionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Cancel subscriptions. */
final class CancelSubscriptionController extends Controller
{
    /** Cancel at the end of the paid period, with an optional reason. */
    public function store(CancelSubscriptionRequest $request, Workspace $workspace, #[CurrentUser] User $user, CancelSubscription $cancelSubscription): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        $subscription = $cancelSubscription->handle(
            $workspace,
            $user,
            $request->enum('reason', CancellationReason::class),
            $request->filled('comment') ? $request->string('comment')->toString() : null,
        );

        return ApiResponse::success(['subscription' => SubscriptionResource::make($subscription->load('plan'))], 'Subscription cancelled.');
    }
}
