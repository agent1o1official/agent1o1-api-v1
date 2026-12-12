<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\CancelSubscription;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\SubscriptionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Cancel subscriptions. */
final class CancelSubscriptionController extends Controller
{
    /** Cancel at the end of the paid period. */
    public function store(Workspace $workspace, CancelSubscription $cancelSubscription): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        return ApiResponse::success(['subscription' => SubscriptionResource::make($cancelSubscription->handle($workspace)->load('plan'))], 'Subscription cancelled.');
    }
}
