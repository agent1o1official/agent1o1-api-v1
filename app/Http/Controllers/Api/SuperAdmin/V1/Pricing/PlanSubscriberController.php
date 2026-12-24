<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Pricing;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Billing\Plan;
use App\Models\Billing\Subscription;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\JsonResponse;

/** List the workspaces subscribed to a plan. */
final readonly class PlanSubscriberController
{
    /** List them, newest first. */
    public function index(AdminRequest $request, Plan $plan): JsonResponse
    {
        $page = Subscription::query()->with(['workspace' => function (BelongsTo $workspace): void {
            $workspace->withTrashed();
        }])->where('plan_id', $plan->id)->latest()->paginate($request->perPage());

        return ApiResponse::success(['data' => array_values(array_map(fn (Subscription $subscription): array => ['id' => $subscription->id, 'workspace' => ['id' => $subscription->workspace->id, 'name' => $subscription->workspace->name], 'gateway' => $subscription->gateway->value, 'status' => $subscription->status->value, 'interval' => $subscription->interval?->value, 'ends_at' => $subscription->ends_at, 'created_at' => $subscription->created_at], $page->items())), 'total' => $page->total()]);
    }
}
