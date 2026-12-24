<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\SubscriptionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Subscription;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show and change a workspace's subscription. */
final class SubscriptionController extends Controller
{
    /** Show the subscription that entitles the workspace, if any. */
    public function show(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingView]);

        $subscription = $workspace->activeSubscription();

        return ApiResponse::success(['subscription' => $subscription instanceof Subscription ? SubscriptionResource::make($subscription) : null]);
    }
}
