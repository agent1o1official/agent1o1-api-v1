<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Billing;

use App\Actions\Billing\ResumeSubscription;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Billing\SubscriptionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Resume cancelled subscriptions. */
final class ResumeSubscriptionController extends Controller
{
    /** Undo the cancellation. */
    public function store(Workspace $workspace, ResumeSubscription $resumeSubscription): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::BillingManage]);

        return ApiResponse::success(['subscription' => SubscriptionResource::make($resumeSubscription->handle($workspace)->load('plan'))], 'Subscription resumed.');
    }
}
